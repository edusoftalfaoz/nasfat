<?php

namespace Tests\Feature;

use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\StudentFee;
use App\Notifications\PaymentReceived;
use App\Services\FeeException;
use App\Services\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

class FeeTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    private FeeService $fees;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->fees = app(FeeService::class);
        config(['services.paystack.secret' => 'sk_test_unit_secret']);
    }

    private function invoice(array $over = [], array $items = [['name' => 'Tuition', 'amount' => 80000], ['name' => 'PTA', 'amount' => 20000]]): StudentFee
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);

        return $this->fees->createInvoice($students[0], $over + ['title' => 'First Term', 'session' => '2026/2027', 'term' => 'First Term', 'allow_installments' => true, 'min_installment' => 10000], $items);
    }

    private function fakePaystack(int $kobo, string $status = 'success'): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory()); // a fresh factory, so a later call replaces an earlier fake
        Http::fake([
            '*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'access_code' => 'x', 'reference' => 'r']]),
            '*/transaction/verify/*' => fn ($req) => Http::response(['status' => true, 'data' => [
                'id' => 998877, 'status' => $status, 'amount' => $kobo, 'currency' => 'NGN', 'channel' => 'card',
                'reference' => basename(parse_url($req->url(), PHP_URL_PATH)), 'authorization' => ['bank' => 'GTB', 'last4' => '4081'],
            ]]),
        ]);
    }

    // ---------------------------------------------------------------- invoices

    public function test_invoice_totals_are_calculated_from_items(): void
    {
        $inv = $this->invoice();
        $this->assertSame('100000.00', $inv->subtotal);
        $this->assertSame('100000.00', $inv->balance);
        $this->assertSame('unpaid', $inv->status);
        $this->assertCount(2, $inv->items);
        $this->assertSame('JSS 1A', $inv->class_name);
    }

    public function test_generating_from_a_structure_bills_each_student_once(): void
    {
        [$class] = $this->classWithStudents(['Ada Obi', 'Bola Ade']);
        $structure = FeeStructure::create(['name' => 'JSS1 T1', 'session' => '2026/2027', 'term' => 'First Term', 'school_class_id' => $class->id, 'allow_installments' => true, 'min_installment' => 5000]);
        $structure->items()->createMany([['name' => 'Tuition', 'amount' => 50000], ['name' => 'Uniform', 'amount' => 15000.50]]);

        $first = $this->fees->generateForStructure($structure);
        $second = $this->fees->generateForStructure($structure);

        $this->assertSame(['created' => 2, 'skipped' => 0], $first);
        $this->assertSame(['created' => 0, 'skipped' => 2], $second);
        $this->assertSame(2, StudentFee::count());
        $this->assertSame('65000.50', StudentFee::first()->total);
    }

    public function test_discount_cannot_push_invoice_below_what_is_paid(): void
    {
        $inv = $this->invoice();
        $this->fees->recordOfflinePayment($inv, 60000, 'cash', null);

        $this->fees->applyDiscount($inv, 30000);
        $this->assertSame('70000.00', $inv->fresh()->total);

        $this->expectException(FeeException::class);
        $this->fees->applyDiscount($inv, 50000); // total would be 50k < 60k already paid
    }

    public function test_full_waiver_marks_invoice_paid(): void
    {
        $inv = $this->invoice();
        $this->fees->applyDiscount($inv, 100000);
        $this->assertSame('paid', $inv->fresh()->status);
    }

    // ---------------------------------------------------------------- offline payments

    public function test_staff_can_record_instalments_until_paid(): void
    {
        $inv = $this->invoice();
        $staff = $this->staff(['fee_payments.record']);

        $p1 = $this->fees->recordOfflinePayment($inv, 40000, 'cash', $staff, null, 'first part');
        $this->assertSame('partial', $inv->fresh()->status);
        $this->assertSame('60000.00', $inv->fresh()->balance);
        $this->assertStringStartsWith('RCT-', $p1->receipt_no);
        $this->assertSame($staff->id, $p1->recorded_by);

        $this->fees->recordOfflinePayment($inv, 60000, 'bank_transfer', $staff, null, null, 'TRF123');
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertSame('0.00', $inv->fresh()->balance);
    }

    public function test_cannot_overpay_or_pay_zero_or_use_the_online_method_offline(): void
    {
        $inv = $this->invoice();
        foreach ([[100000.01, 'cash'], [0, 'cash'], [-5, 'cash'], [1000, 'paystack']] as [$amount, $method]) {
            try {
                $this->fees->recordOfflinePayment($inv, $amount, $method, null);
                $this->fail("{$amount}/{$method} should be rejected");
            } catch (FeeException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(0, FeePayment::count());
    }

    public function test_reversing_a_payment_restores_the_balance_and_keeps_the_record(): void
    {
        $inv = $this->invoice();
        $p = $this->fees->recordOfflinePayment($inv, 100000, 'cash', null);
        $this->assertSame('paid', $inv->fresh()->status);

        $this->fees->reversePayment($p, $this->staff(), 'Bounced cheque');

        $this->assertSame('unpaid', $inv->fresh()->status);
        $this->assertSame('100000.00', $inv->fresh()->balance);
        $this->assertSame('reversed', $p->fresh()->status);
        $this->assertSame('Bounced cheque', $p->fresh()->reversal_reason);
    }

    public function test_invoice_with_payments_cannot_be_cancelled_but_unpaid_can(): void
    {
        $paid = $this->invoice();
        $this->fees->recordOfflinePayment($paid, 1000, 'cash', null);
        $this->assertThrows(fn () => $this->fees->cancel($paid), FeeException::class);

        $unpaid = $this->invoice();
        $this->fees->cancel($unpaid);
        $this->assertSame('cancelled', $unpaid->fresh()->status);
        $this->assertThrows(fn () => $this->fees->recordOfflinePayment($unpaid, 1000, 'cash', null), FeeException::class);
    }

    // ---------------------------------------------------------------- instalment rules

    public function test_instalment_rules_are_enforced_for_online_payment(): void
    {
        $inv = $this->invoice(); // 100,000, min part-payment 10,000

        $this->assertSame(1_000_000, $this->fees->assertPayableAmount($inv, 10000));
        $this->assertSame(10_000_000, $this->fees->assertPayableAmount($inv, 100000));
        foreach ([9999.99, 0, -1, 100000.01] as $bad) {
            $this->assertThrows(fn () => $this->fees->assertPayableAmount($inv, $bad), FeeException::class);
        }

        // the last small remainder may be below the minimum
        $this->fees->recordOfflinePayment($inv, 95000, 'cash', null);
        $this->assertSame(500_000, $this->fees->assertPayableAmount($inv->fresh(), 5000));
    }

    public function test_full_payment_only_invoices_reject_part_payment(): void
    {
        $inv = $this->invoice(['allow_installments' => false]);
        $this->assertThrows(fn () => $this->fees->assertPayableAmount($inv, 50000), FeeException::class);
        $this->assertSame(10_000_000, $this->fees->assertPayableAmount($inv, 100000));
    }

    // ---------------------------------------------------------------- Paystack

    public function test_starting_an_online_payment_sends_kobo_and_creates_a_pending_payment(): void
    {
        $this->fakePaystack(2_500_000);
        $inv = $this->invoice();

        $r = $this->fees->startOnlinePayment($inv, $inv->student, 25000);

        $this->assertSame('https://checkout.paystack.com/abc', $r['url']);
        $this->assertSame('pending', $r['payment']->status);
        $this->assertSame('0.00', $inv->fresh()->amount_paid); // nothing credited until Paystack confirms

        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/transaction/initialize')
            && $req['amount'] === 2_500_000
            && $req['email'] === $inv->student->email
            && $req['currency'] === 'NGN'
            && $req['reference'] === $r['payment']->reference
            && $req->hasHeader('Authorization', 'Bearer sk_test_unit_secret'));
    }

    public function test_a_student_cannot_pay_someone_elses_invoice(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        [, $others] = $this->classWithStudents(['Mallory'], 'JSS 3C');

        $this->assertThrows(fn () => $this->fees->startOnlinePayment($inv, $others[0], 10000), FeeException::class);
        $this->assertSame(0, FeePayment::count());
    }

    public function test_paystack_outage_leaves_a_failed_payment_and_a_friendly_error(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        $inv = $this->invoice();

        try {
            $this->fees->startOnlinePayment($inv, $inv->student, 10000);
            $this->fail('expected FeeException');
        } catch (FeeException $e) {
            $this->assertStringContainsString('payment provider', $e->getMessage());
        }
        $this->assertSame('failed', FeePayment::first()->status);
    }

    public function test_online_payment_is_unavailable_without_keys(): void
    {
        config(['services.paystack.secret' => null]);
        $inv = $this->invoice();
        $this->assertThrows(fn () => $this->fees->startOnlinePayment($inv, $inv->student, 10000), FeeException::class);
    }

    public function test_callback_verifies_with_paystack_and_credits_exactly_once(): void
    {
        Notification::fake();
        $this->fakePaystack(2_500_000);
        $inv = $this->invoice();
        $payment = $this->fees->startOnlinePayment($inv, $inv->student, 25000)['payment'];

        $this->get(route('fees.paystack.callback', ['reference' => $payment->reference]))->assertRedirect();
        $this->get(route('fees.paystack.callback', ['trxref' => $payment->reference]))->assertRedirect(); // user refreshes

        $inv->refresh();
        $this->assertSame('25000.00', $inv->amount_paid);
        $this->assertSame('partial', $inv->status);
        $payment->refresh();
        $this->assertSame('success', $payment->status);
        $this->assertSame('card', $payment->channel);
        $this->assertNotNull($payment->receipt_no);
        $this->assertArrayNotHasKey('last4', $payment->gateway_response ?? []); // no card details stored
        Notification::assertSentToTimes($inv->student, PaymentReceived::class, 1);
    }

    public function test_a_tampered_amount_is_never_credited(): void
    {
        $this->fakePaystack(100); // Paystack says only ₦1 was charged
        $inv = $this->invoice();
        $payment = $this->fees->startOnlinePayment($inv, $inv->student, 50000)['payment'];

        $this->fees->verifyAndConfirm($payment->reference);

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('0.00', $inv->fresh()->amount_paid);
        $this->assertStringContainsString('mismatch', $payment->fresh()->note);
    }

    public function test_abandoned_checkout_is_marked_failed_and_can_be_retried(): void
    {
        $this->fakePaystack(1_000_000, 'abandoned');
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];
        $this->fees->verifyAndConfirm($p->reference);
        $this->assertSame('failed', $p->fresh()->status);

        $this->fakePaystack(1_000_000);
        $this->fees->verifyAndConfirm($p->reference); // late success is still honoured
        $this->assertSame('success', $p->fresh()->status);
        $this->assertSame('10000.00', $inv->fresh()->amount_paid);
    }

    // ---------------------------------------------------------------- webhook

    private function webhook(string $reference, int $kobo, ?string $signature = null, string $event = 'charge.success')
    {
        $body = json_encode(['event' => $event, 'data' => ['id' => 5551, 'status' => 'success', 'reference' => $reference, 'amount' => $kobo, 'currency' => 'NGN', 'channel' => 'bank']]);
        $signature ??= hash_hmac('sha512', $body, 'sk_test_unit_secret');

        return $this->call('POST', route('webhooks.paystack'), [], [], [], [
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json',
        ], $body);
    }

    public function test_webhook_with_valid_signature_credits_the_invoice_without_csrf_or_login(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];

        $this->webhook($p->reference, 1_000_000)->assertOk();

        $this->assertSame('10000.00', $inv->fresh()->amount_paid);
        $this->assertSame('bank', $p->fresh()->channel);
    }

    public function test_webhook_replays_and_callback_races_never_double_credit(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];

        $this->webhook($p->reference, 1_000_000)->assertOk();
        $this->webhook($p->reference, 1_000_000)->assertOk();
        $this->get(route('fees.paystack.callback', ['reference' => $p->reference]));

        $this->assertSame('10000.00', $inv->fresh()->amount_paid);
        $this->assertSame(1, FeePayment::where('status', 'success')->count());
    }

    public function test_webhook_with_bad_or_missing_signature_is_rejected_and_credits_nothing(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];

        $this->webhook($p->reference, 1_000_000, 'deadbeef')->assertStatus(401);
        $this->webhook($p->reference, 1_000_000, '')->assertStatus(401);
        $this->assertSame('0.00', $inv->fresh()->amount_paid);
    }

    public function test_webhook_for_unknown_reference_or_other_events_is_acknowledged_and_ignored(): void
    {
        $this->webhook('SOMEONE-ELSES-REF', 500)->assertOk();
        $this->webhook('X', 500, null, 'transfer.success')->assertOk();
        $this->assertSame(0, FeePayment::count());
    }

    public function test_webhook_with_wrong_amount_does_not_credit(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];

        $this->webhook($p->reference, 1_000)->assertOk();

        $this->assertSame('0.00', $inv->fresh()->amount_paid);
        $this->assertSame('failed', $p->fresh()->status);
    }

    // ---------------------------------------------------------------- receipts / access

    public function test_receipt_pdf_is_only_for_the_owner_or_authorised_staff(): void
    {
        $inv = $this->invoice();
        $payment = $this->fees->recordOfflinePayment($inv, 20000, 'cash', null);
        [, $other] = $this->classWithStudents(['Mallory'], 'JSS 3C');

        $this->get(route('fees.receipt', $payment))->assertRedirect(); // guests go to login

        $this->actingAs($other[0])->get(route('fees.receipt', $payment))->assertForbidden();
        $this->actingAs($this->staff(['students.view']))->get(route('fees.receipt', $payment))->assertForbidden();

        $this->actingAs($inv->student)->get(route('fees.receipt', $payment))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->staff(['fee_payments.view']))->get(route('fees.receipt', $payment))->assertOk();
    }

    public function test_pending_payments_have_no_receipt(): void
    {
        $this->fakePaystack(1_000_000);
        $inv = $this->invoice();
        $p = $this->fees->startOnlinePayment($inv, $inv->student, 10000)['payment'];

        $this->actingAs($inv->student)->get(route('fees.receipt', $p))->assertNotFound();
    }
}
