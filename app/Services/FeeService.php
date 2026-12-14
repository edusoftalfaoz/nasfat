<?php

namespace App\Services;

use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\StudentFee;
use App\Models\User;
use App\Notifications\PaymentReceived;
use App\Support\Money;
use App\Support\Results\ClassRoster;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * All fee business rules live here so the staff screens, the student portal, the Paystack callback and
 * the Paystack webhook can never disagree about what a payment does.
 */
class FeeService
{
    public function __construct(private readonly PaystackService $paystack) {}

    /* ------------------------------------------------------------------ invoices */

    /** @param array<int, array{name:string, amount:numeric}> $items */
    public function createInvoice(User $student, array $header, array $items, ?int $createdBy = null): StudentFee
    {
        $items = collect($items)->filter(fn ($i) => filled($i['name'] ?? null) && (float) ($i['amount'] ?? 0) > 0)->values();
        if ($items->isEmpty()) {
            throw new FeeException('An invoice needs at least one fee item with an amount.');
        }

        return DB::transaction(function () use ($student, $header, $items, $createdBy) {
            $subtotal = Money::fromKobo($items->sum(fn ($i) => Money::toKobo($i['amount'])));

            $invoice = StudentFee::create([
                'invoice_no' => $this->newInvoiceNumber(),
                'user_id' => $student->id,
                'student_name' => $student->name,
                'class_id' => $student->student_class,
                'class_name' => $student->class?->name,
                'fee_structure_id' => $header['fee_structure_id'] ?? null,
                'title' => $header['title'],
                'session' => $header['session'] ?? null,
                'term' => $header['term'] ?? null,
                'subtotal' => $subtotal,
                'discount' => 0,
                'total' => $subtotal,
                'amount_paid' => 0,
                'status' => StudentFee::UNPAID,
                'due_date' => $header['due_date'] ?? null,
                'allow_installments' => $header['allow_installments'] ?? true,
                'min_installment' => $header['min_installment'] ?? 0,
                'notes' => $header['notes'] ?? null,
                'created_by' => $createdBy,
            ]);

            $invoice->items()->createMany($items->map(fn ($i) => ['name' => $i['name'], 'amount' => $i['amount']])->all());

            return $invoice;
        });
    }

    /** Bill every student in a class from a structure. Safe to run twice: existing invoices are skipped. */
    public function generateForStructure(FeeStructure $structure, ?int $classId = null, ?int $createdBy = null): array
    {
        $classId ??= $structure->school_class_id;
        if (! $classId) {
            throw new FeeException('Choose which class to generate invoices for.');
        }

        $structure->loadMissing('items');
        if ($structure->items->isEmpty()) {
            throw new FeeException('This fee structure has no items yet.');
        }

        $items = $structure->items->map(fn ($i) => ['name' => $i->name, 'amount' => $i->amount])->all();
        $created = $skipped = 0;

        foreach (ClassRoster::forClass($classId) as $student) {
            if (StudentFee::where(['user_id' => $student->id, 'fee_structure_id' => $structure->id])->exists()) {
                $skipped++;
                continue;
            }
            try {
                $this->createInvoice($student, [
                    'fee_structure_id' => $structure->id,
                    'title' => $structure->name,
                    'session' => $structure->session,
                    'term' => $structure->term,
                    'due_date' => $structure->due_date,
                    'allow_installments' => $structure->allow_installments,
                    'min_installment' => $structure->min_installment,
                ], $items, $createdBy);
                $created++;
            } catch (UniqueConstraintViolationException) {
                $skipped++; // someone else generated it a split second ago
            }
        }

        return compact('created', 'skipped');
    }

    public function applyDiscount(StudentFee $invoice, float|string $discount, ?string $note = null): StudentFee
    {
        return DB::transaction(function () use ($invoice, $discount, $note) {
            $invoice = StudentFee::lockForUpdate()->findOrFail($invoice->id);
            $this->assertNotCancelled($invoice);

            $discountKobo = Money::toKobo($discount);
            $subtotalKobo = Money::toKobo($invoice->subtotal);

            if ($discountKobo < 0 || $discountKobo > $subtotalKobo) {
                throw new FeeException('A discount must be between ₦0 and the invoice subtotal (' . Money::format($invoice->subtotal) . ').');
            }
            if ($subtotalKobo - $discountKobo < Money::toKobo($invoice->amount_paid)) {
                throw new FeeException('That discount would make the invoice smaller than what has already been paid (' . Money::format($invoice->amount_paid) . ').');
            }

            $invoice->discount = Money::fromKobo($discountKobo);
            $invoice->total = Money::fromKobo($subtotalKobo - $discountKobo);
            if ($note) {
                $invoice->notes = trim(($invoice->notes ? $invoice->notes . "\n" : '') . $note);
            }

            return $this->recalculate($invoice);
        });
    }

    public function cancel(StudentFee $invoice): StudentFee
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = StudentFee::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->payments()->where('status', FeePayment::SUCCESS)->exists()) {
                throw new FeeException('This invoice has payments on it. Reverse them first, or apply a discount instead.');
            }
            $invoice->forceFill(['status' => StudentFee::CANCELLED, 'cancelled_at' => now()])->save();

            return $invoice;
        });
    }

    /* ------------------------------------------------------------------ offline payments (staff) */

    public function recordOfflinePayment(StudentFee $invoice, float|string $amount, string $method, ?User $recordedBy, ?string $paidOn = null, ?string $note = null, ?string $externalReference = null): FeePayment
    {
        if (! array_key_exists($method, FeePayment::METHODS) || $method === 'paystack') {
            throw new FeeException('Choose how the money was received (cash, transfer, POS...).');
        }

        return DB::transaction(function () use ($invoice, $amount, $method, $recordedBy, $paidOn, $note, $externalReference) {
            $invoice = StudentFee::lockForUpdate()->findOrFail($invoice->id);
            $this->assertNotCancelled($invoice);

            $kobo = Money::toKobo($amount);
            $balance = Money::toKobo($invoice->total) - Money::toKobo($invoice->amount_paid);

            if ($kobo <= 0) {
                throw new FeeException('Enter an amount greater than zero.');
            }
            if ($kobo > $balance) {
                throw new FeeException('That is more than the outstanding balance of ' . Money::format($balance / 100) . '.');
            }

            $payment = FeePayment::create([
                'student_fee_id' => $invoice->id,
                'user_id' => $invoice->user_id,
                'reference' => 'MAN-' . Str::upper(Str::random(14)),
                'amount' => Money::fromKobo($kobo),
                'method' => $method,
                'status' => FeePayment::SUCCESS,
                'gateway_reference' => $externalReference,
                'note' => $note,
                'paid_on' => $paidOn ?: now()->toDateString(),
                'paid_at' => now(),
                'recorded_by' => $recordedBy?->id,
            ]);
            $payment->forceFill(['receipt_no' => $this->receiptNumber($payment)])->save();

            $this->recalculate($invoice);

            return $payment;
        });
    }

    public function reversePayment(FeePayment $payment, User $by, string $reason): FeePayment
    {
        return DB::transaction(function () use ($payment, $by, $reason) {
            $payment = FeePayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== FeePayment::SUCCESS) {
                throw new FeeException('Only a successful payment can be reversed.');
            }
            $payment->forceFill([
                'status' => FeePayment::REVERSED,
                'reversed_by' => $by->id,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ])->save();

            $this->recalculate(StudentFee::lockForUpdate()->findOrFail($payment->student_fee_id));

            return $payment;
        });
    }

    /* ------------------------------------------------------------------ online payments (Paystack) */

    /** Validate what the student wants to pay now, against the invoice's instalment rules. Throws FeeException. */
    public function assertPayableAmount(StudentFee $invoice, float|string $amount): int
    {
        $this->assertNotCancelled($invoice);
        if (! $invoice->isPayable()) {
            throw new FeeException('This invoice is already fully paid.');
        }

        $kobo = Money::toKobo($amount);
        $balance = Money::toKobo($invoice->balance);

        if ($kobo <= 0) {
            throw new FeeException('Enter an amount greater than zero.');
        }
        if ($kobo > $balance) {
            throw new FeeException('You cannot pay more than the outstanding balance of ' . Money::format($invoice->balance) . '.');
        }
        if ($kobo < $balance) {
            if (! $invoice->allow_installments) {
                throw new FeeException('This fee must be paid in full (' . Money::format($invoice->balance) . '). Part payment is not allowed.');
            }
            $min = Money::toKobo($invoice->min_installment);
            if ($min > 0 && $kobo < min($min, $balance)) {
                throw new FeeException('The smallest part-payment allowed is ' . Money::format($min / 100) . '.');
            }
        }

        return $kobo;
    }

    /** @return array{payment: FeePayment, url: string} */
    public function startOnlinePayment(StudentFee $invoice, User $payer, float|string $amount): array
    {
        if ($invoice->user_id !== $payer->id) {
            throw new FeeException('This invoice belongs to another student.');
        }
        if (! $this->paystack->configured()) {
            throw new FeeException('Online payment is not available yet. Please pay at the school bursary.');
        }

        $kobo = $this->assertPayableAmount($invoice, $amount);

        $payment = FeePayment::create([
            'student_fee_id' => $invoice->id,
            'user_id' => $payer->id,
            'reference' => 'FEE' . $invoice->id . '-' . Str::upper(Str::random(12)),
            'amount' => Money::fromKobo($kobo),
            'method' => 'paystack',
            'status' => FeePayment::PENDING,
            'payer_email' => $payer->email,
        ]);

        try {
            $init = $this->paystack->initialize($payer->email, $kobo, $payment->reference, route('fees.paystack.callback'), [
                'invoice_no' => $invoice->invoice_no,
                'student_id' => $payer->id,
                'custom_fields' => [['display_name' => 'Invoice', 'variable_name' => 'invoice_no', 'value' => $invoice->invoice_no]],
            ]);
        } catch (\Throwable $e) {
            $payment->forceFill(['status' => FeePayment::FAILED, 'note' => 'Could not start the payment.'])->save();
            throw new FeeException($e instanceof PaystackException ? $e->getMessage() : 'We could not start the payment. Please try again.');
        }

        return ['payment' => $payment, 'url' => $init['authorization_url']];
    }

    /** Called by the browser callback: ask Paystack what really happened, then apply it. */
    public function verifyAndConfirm(string $reference): ?FeePayment
    {
        $payment = FeePayment::where('reference', $reference)->first();
        if (! $payment) {
            return null;
        }
        if ($payment->status === FeePayment::SUCCESS) {
            return $payment;
        }

        return $this->confirmOnline($reference, $this->paystack->verify($reference));
    }

    /**
     * Apply a Paystack transaction (from verify() or a webhook) to our records.
     * Idempotent: running it any number of times, from any source, in any order, credits the invoice once.
     *
     * @param  array<string, mixed>  $data  Paystack's transaction object
     */
    public function confirmOnline(string $reference, array $data): ?FeePayment
    {
        $notify = null;

        $payment = DB::transaction(function () use ($reference, $data, &$notify) {
            $payment = FeePayment::where('reference', $reference)->lockForUpdate()->first();
            if (! $payment) {
                return null; // not ours (e.g. another app sharing the Paystack account)
            }
            if (in_array($payment->status, [FeePayment::SUCCESS, FeePayment::REVERSED], true)) {
                return $payment;
            }

            $status = $data['status'] ?? null;

            if ($status !== 'success') {
                if (in_array($status, ['failed', 'abandoned', 'reversed'], true)) {
                    $payment->forceFill(['status' => FeePayment::FAILED, 'gateway_response' => $this->safeGateway($data)])->save();
                }

                return $payment; // still pending / ongoing
            }

            // Never trust the status alone: the amount and currency must be exactly what we asked for.
            $paidKobo = (int) ($data['amount'] ?? 0);
            if ($paidKobo !== Money::toKobo($payment->amount) || ($data['currency'] ?? 'NGN') !== 'NGN') {
                Log::critical('Paystack amount mismatch', ['reference' => $reference, 'expected' => $payment->amount, 'got' => $paidKobo]);
                $payment->forceFill([
                    'status' => FeePayment::FAILED,
                    'note' => 'Amount mismatch with the gateway. Needs manual review.',
                    'gateway_response' => $this->safeGateway($data),
                ])->save();

                return $payment;
            }

            $invoice = StudentFee::lockForUpdate()->findOrFail($payment->student_fee_id);
            $balance = Money::toKobo($invoice->total) - Money::toKobo($invoice->amount_paid);

            $payment->forceFill([
                'status' => FeePayment::SUCCESS,
                'channel' => $data['channel'] ?? null,
                'gateway_reference' => isset($data['id']) ? (string) $data['id'] : null,
                'gateway_response' => $this->safeGateway($data),
                'paid_at' => now(),
                'paid_on' => now()->toDateString(),
            ]);
            if ($paidKobo > $balance || $invoice->status === StudentFee::CANCELLED) {
                // Money really arrived but the invoice changed meanwhile (paid twice / discounted / cancelled).
                $payment->note = 'Review needed: payment received when balance was ' . Money::format(max($balance, 0) / 100) . '. Refund or re-allocate.';
                Log::warning('Paystack payment exceeds balance', ['reference' => $reference]);
            }
            $payment->save();
            $payment->forceFill(['receipt_no' => $this->receiptNumber($payment)])->save();

            if ($invoice->status !== StudentFee::CANCELLED) {
                $this->recalculate($invoice);
            }

            $notify = $payment;

            return $payment;
        });

        if ($notify) {
            $this->sendReceipt($notify);
        }

        return $payment;
    }

    /* ------------------------------------------------------------------ helpers */

    /** Recompute amount_paid and status from the ledger. The ledger (successful payments) is the truth. */
    public function recalculate(StudentFee $invoice): StudentFee
    {
        $paidKobo = (int) $invoice->payments()->where('status', FeePayment::SUCCESS)->get()->sum(fn ($p) => Money::toKobo($p->amount));
        $totalKobo = Money::toKobo($invoice->total);

        $invoice->amount_paid = Money::fromKobo($paidKobo);
        if ($invoice->status !== StudentFee::CANCELLED) {
            $invoice->status = match (true) {
                $paidKobo >= $totalKobo => StudentFee::PAID,
                $paidKobo > 0 => StudentFee::PARTIAL,
                default => StudentFee::UNPAID,
            };
        }
        $invoice->save();

        return $invoice;
    }

    private function assertNotCancelled(StudentFee $invoice): void
    {
        if ($invoice->status === StudentFee::CANCELLED) {
            throw new FeeException('This invoice has been cancelled.');
        }
    }

    private function newInvoiceNumber(): string
    {
        do {
            $number = 'INV-' . now()->format('Y') . '-' . Str::upper(Str::random(7));
        } while (StudentFee::where('invoice_no', $number)->exists());

        return $number;
    }

    private function receiptNumber(FeePayment $payment): string
    {
        return 'RCT-' . now()->format('Y') . '-' . str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
    }

    /** Keep what's useful for reconciliation; never store card/authorization details. */
    private function safeGateway(array $data): array
    {
        return array_filter([
            'id' => $data['id'] ?? null,
            'status' => $data['status'] ?? null,
            'reference' => $data['reference'] ?? null,
            'amount' => $data['amount'] ?? null,
            'currency' => $data['currency'] ?? null,
            'channel' => $data['channel'] ?? null,
            'paid_at' => $data['paid_at'] ?? null,
            'gateway_response' => $data['gateway_response'] ?? null,
            'bank' => $data['authorization']['bank'] ?? null,
        ], fn ($v) => $v !== null);
    }

    private function sendReceipt(FeePayment $payment): void
    {
        try {
            $payment->student?->notify(new PaymentReceived($payment->fresh('invoice')));
        } catch (\Throwable $e) {
            report($e); // a mail problem must never undo or hide a successful payment
        }
    }
}
