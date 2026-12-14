<?php

namespace Tests\Feature;

use App\Filament\Resources\ResultRootResource\Pages\ListResultRoots;
use App\Filament\Resources\ResultUploadResource\Pages\CreateResultUpload;
use App\Filament\Resources\ResultUploadResource\Pages\ListResultUploads;
use App\Filament\Resources\ResultUploadResource\Pages\ManualEntry;
use App\Filament\Resources\FeeStructureResource\Pages\ListFeeStructures;
use App\Filament\Resources\StudentFeeResource\Pages\ListStudentFees;
use App\Filament\Resources\StudentFeeResource\Pages\CreateStudentFee;
use App\Filament\Resources\FeePaymentResource\Pages\ListFeePayments;
use App\Filament\Student\Resources\MyFeeResource\Pages\ListMyFees;
use App\Filament\Student\Resources\MyFeeResource\Pages\ViewMyFee;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\ResultUpload;
use App\Models\StudentFee;
use App\Services\FeeService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

class UiFlowsTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        Storage::fake('local');
    }

    private function admin()
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $this->actingAs($this->staff(admin: true))->app['auth']->user();
    }

    private function xlsxFile(array $rows, string $name = 'scores.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'x') . '.xlsx';
        $w = new Writer();
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return UploadedFile::fake()->createWithContent($name, file_get_contents($path));
    }

    private function invoice(int $total = 100000, array $over = [])
    {
        [, $students] = $this->classWithStudents(['Ada Obi']);

        return app(FeeService::class)->createInvoice($students[0], $over + ['title' => 'First Term', 'session' => '2026/2027', 'term' => 'First Term', 'allow_installments' => true, 'min_installment' => 10000], [['name' => 'Tuition', 'amount' => $total]]);
    }

    // ================================================================ results

    public function test_template_modal_on_the_result_root_table_downloads_a_file_with_student_names(): void
    {
        $this->admin();
        [$class] = $this->classWithStudents();
        $root = $this->resultRoot();

        Livewire::test(ListResultRoots::class)
            ->callTableAction('download_template', $root, ['class_id' => $class->id, 'format' => 'xlsx'])
            ->assertHasNoTableActionErrors()
            ->assertFileDownloaded('first_term_2026_jss_1a_template.xlsx');
    }

    public function test_template_requires_a_class(): void
    {
        $this->admin();
        $root = $this->resultRoot();

        Livewire::test(ListResultRoots::class)
            ->callTableAction('download_template', $root, ['format' => 'xlsx'])
            ->assertHasTableActionErrors(['class_id' => 'required']);
    }

    public function test_template_can_be_downloaded_from_the_uploads_page_as_csv(): void
    {
        $this->admin();
        [$class] = $this->classWithStudents();
        $root = $this->resultRoot();

        Livewire::test(ListResultUploads::class)
            ->callTableAction('download_template', data: ['result_root_id' => $root->id, 'class_id' => $class->id, 'format' => 'csv'])
            ->assertFileDownloaded('first_term_2026_jss_1a_template.csv');
    }

    public function test_a_teacher_without_the_template_permission_does_not_see_the_button(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(['result_uploads.view', 'result_roots.view']));

        Livewire::test(ListResultUploads::class)->assertTableActionHidden('download_template');
        $this->actingAs($this->staff(['result_uploads.view', 'result_uploads.download_template']));
        Livewire::test(ListResultUploads::class)->assertTableActionVisible('download_template');
    }

    public function test_uploading_an_excel_file_through_the_form_saves_graded_results(): void
    {
        $this->admin();
        [$class, $s] = $this->classWithStudents();
        $root = $this->resultRoot();
        $subject = $this->subject();

        $file = $this->xlsxFile([
            ['Student_ID', 'Student_Name', 'Reg_No', '1st CA - 20', '2nd CA - 20', 'Exam - 60'],
            [$s[0]->id, 'Ada Obi', 'REG/001', 18, 18, 50],
            [$s[1]->id, 'Bola Ade', 'REG/002', 10, 10, 30],
            [$s[2]->id, 'Chidi Eze', 'REG/003', 5, 5, 10],
        ]);

        Livewire::test(CreateResultUpload::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'file_path' => $file])
            ->call('create')
            ->assertHasNoFormErrors();

        $upload = ResultUpload::firstOrFail();
        $this->assertSame('XLSX', $upload->methodLabel());
        $this->assertSame(86, $upload->items()[$s[0]->id]['total']);
        $this->assertSame('1st', $upload->items()[$s[0]->id]['position']);
        $this->assertSame('3rd', $upload->items()[$s[2]->id]['position']);
        Storage::disk('local')->assertExists($upload->storedFile());
    }

    public function test_uploading_a_csv_through_the_form_works_too(): void
    {
        $this->admin();
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $file = UploadedFile::fake()->createWithContent('scores.csv', "Student_ID,Student_Name,Reg_No,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},Ada Obi,REG/001,15,15,40\n");

        Livewire::test(CreateResultUpload::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $this->subject()->id, 'file_path' => $file])
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame('CSV', ResultUpload::first()->methodLabel());
        $this->assertSame(70, ResultUpload::first()->items()[$s[0]->id]['total']);
    }

    public function test_a_bad_file_is_rejected_with_nothing_saved(): void
    {
        $this->admin();
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $file = $this->xlsxFile([
            ['Student_ID', 'Student_Name', 'Reg_No', '1st CA - 20', '2nd CA - 20', 'Exam - 60'],
            [$s[0]->id, 'Ada Obi', 'REG/001', 99, 10, 10],
        ]);

        Livewire::test(CreateResultUpload::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $this->subject()->id, 'file_path' => $file])
            ->call('create')
            ->assertNotified();

        $this->assertSame(0, ResultUpload::count());
    }

    public function test_manual_entry_screen_loads_the_class_and_saves(): void
    {
        $this->admin();
        [$class, $s] = $this->classWithStudents(['Ada Obi', 'Bola Ade']);
        $root = $this->resultRoot();
        $subject = $this->subject();

        $c = Livewire::test(ManualEntry::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $subject->id])
            ->call('loadStudents')
            ->assertSet('loaded', true);

        $this->assertCount(2, $c->get('students'));
        $this->assertCount(3, $c->get('columns'));

        $c->set("scores.{$s[0]->id}.0", '20')->set("scores.{$s[0]->id}.1", '15')->set("scores.{$s[0]->id}.2", '55')
            ->set("scores.{$s[1]->id}.0", '5')
            ->call('save');

        $items = ResultUpload::firstOrFail()->items();
        $this->assertSame(90, $items[$s[0]->id]['total']);
        $this->assertSame(5, $items[$s[1]->id]['total']);

        // reopening shows what was saved
        $again = Livewire::test(ManualEntry::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $subject->id])
            ->call('loadStudents');
        $this->assertSame('55', $again->get("scores.{$s[0]->id}.2"));
    }

    public function test_manual_entry_rejects_a_score_above_the_maximum(): void
    {
        $this->admin();
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        Livewire::test(ManualEntry::class)
            ->fillForm(['result_root_id' => $root->id, 'class_id' => $class->id, 'subject_id' => $this->subject()->id])
            ->call('loadStudents')
            ->set("scores.{$s[0]->id}.0", '21')
            ->call('save');

        $this->assertSame(0, ResultUpload::count());
    }

    // ================================================================ fees: student

    private function paystackFake(int $kobo): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/xyz', 'access_code' => 'a', 'reference' => 'r']])]);
    }

    private function asStudent(StudentFee $invoice)
    {
        Filament::setCurrentPanel(Filament::getPanel('student'));
        $this->actingAs($invoice->student);
    }

    public function test_student_sees_only_their_own_invoices(): void
    {
        $mine = $this->invoice();
        $theirs = $this->invoice();
        $cancelled = $this->invoice();
        app(FeeService::class)->cancel($cancelled);
        $this->asStudent($mine);

        Livewire::test(ListMyFees::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs, $cancelled]);
    }

    public function test_student_cannot_open_someone_elses_invoice(): void
    {
        $mine = $this->invoice();
        $theirs = $this->invoice();
        $this->asStudent($mine);

        $this->get(\App\Filament\Student\Resources\MyFeeResource::getUrl('view', ['record' => $theirs]))->assertNotFound();
        $this->get(\App\Filament\Student\Resources\MyFeeResource::getUrl('view', ['record' => $mine]))->assertOk();
    }

    public function test_student_pays_an_instalment_and_is_sent_to_paystack(): void
    {
        config(['services.paystack.secret' => 'sk_test_x']);
        $this->paystackFake(2_500_000);
        $inv = $this->invoice();
        $this->asStudent($inv);

        Livewire::test(ListMyFees::class)
            ->callTableAction('pay', $inv, ['amount' => 25000])
            ->assertHasNoTableActionErrors()
            ->assertRedirect('https://checkout.paystack.com/xyz');

        $this->assertSame('pending', FeePayment::firstOrFail()->status);
        $this->assertSame('25000.00', FeePayment::first()->amount);
        $this->assertSame('0.00', $inv->fresh()->amount_paid);
    }

    public function test_student_is_told_off_for_a_too_small_or_too_large_instalment(): void
    {
        config(['services.paystack.secret' => 'sk_test_x']);
        $this->paystackFake(0);
        $inv = $this->invoice();
        $this->asStudent($inv);

        foreach ([5000, 100001, 0] as $bad) {
            Livewire::test(ListMyFees::class)->callTableAction('pay', $inv, ['amount' => $bad])->assertHasTableActionErrors(['amount']);
        }
        $this->assertSame(0, FeePayment::count());
    }

    public function test_pay_button_is_hidden_when_paystack_is_not_configured_or_invoice_is_paid(): void
    {
        $inv = $this->invoice();
        $this->asStudent($inv);

        config(['services.paystack.secret' => null]);
        Livewire::test(ListMyFees::class)->assertTableActionHidden('pay', $inv);

        config(['services.paystack.secret' => 'sk_test_x']);
        Livewire::test(ListMyFees::class)->assertTableActionVisible('pay', $inv);

        app(FeeService::class)->recordOfflinePayment($inv, 100000, 'cash', null);
        Livewire::test(ListMyFees::class)->assertTableActionHidden('pay', $inv->fresh());
    }

    public function test_viewing_an_invoice_settles_a_payment_whose_callback_never_arrived(): void
    {
        config(['services.paystack.secret' => 'sk_test_x']);
        $this->paystackFake(0);
        $inv = $this->invoice();
        $payment = app(FeeService::class)->startOnlinePayment($inv, $inv->student, 20000)['payment'];

        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*/transaction/verify/*' => Http::response(['status' => true, 'data' => ['id' => 1, 'status' => 'success', 'amount' => 2_000_000, 'currency' => 'NGN', 'channel' => 'card']])]);

        $this->asStudent($inv);
        Livewire::test(ViewMyFee::class, ['record' => $inv->id])->assertSuccessful();

        $this->assertSame('success', $payment->fresh()->status);
        $this->assertSame('20000.00', $inv->fresh()->amount_paid);
    }

    // ================================================================ fees: staff

    public function test_staff_with_permission_records_a_payment_from_the_invoice_list(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $clerk = $this->staff(roles: ['Accounts Clerk']);
        $this->actingAs($clerk);
        $inv = $this->invoice();

        Livewire::test(ListStudentFees::class)
            ->callTableAction('record_payment', $inv, ['amount' => 30000, 'method' => 'bank_transfer', 'paid_on' => now()->toDateString(), 'reference' => 'TRF-1', 'note' => 'GTB'])
            ->assertHasNoTableActionErrors();

        $p = FeePayment::firstOrFail();
        $this->assertSame($clerk->id, $p->recorded_by);
        $this->assertSame('TRF-1', $p->gateway_reference);
        $this->assertSame('partial', $inv->fresh()->status);
    }

    public function test_staff_cannot_record_more_than_is_owed(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(roles: ['Accounts Clerk']));
        $inv = $this->invoice();

        Livewire::test(ListStudentFees::class)
            ->callTableAction('record_payment', $inv, ['amount' => 100001, 'method' => 'cash', 'paid_on' => now()->toDateString()])
            ->assertHasTableActionErrors(['amount']);
        $this->assertSame(0, FeePayment::count());
    }

    public function test_actions_are_hidden_from_staff_who_lack_the_specific_permission(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $inv = $this->invoice();

        $this->actingAs($this->staff(['fee_invoices.view']));   // can look, nothing else
        Livewire::test(ListStudentFees::class)
            ->assertTableActionHidden('record_payment', $inv)
            ->assertTableActionHidden('discount', $inv)
            ->assertTableActionHidden('cancel_invoice', $inv);

        $this->actingAs($this->staff(roles: ['Accounts Clerk'])); // can record, cannot discount/cancel
        Livewire::test(ListStudentFees::class)
            ->assertTableActionVisible('record_payment', $inv)
            ->assertTableActionHidden('discount', $inv)
            ->assertTableActionHidden('cancel_invoice', $inv);

        $this->actingAs($this->staff(roles: ['Bursar']));
        Livewire::test(ListStudentFees::class)
            ->assertTableActionVisible('record_payment', $inv)
            ->assertTableActionVisible('discount', $inv)
            ->assertTableActionVisible('cancel_invoice', $inv);
    }

    public function test_a_clerk_cannot_force_a_hidden_action(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(['fee_invoices.view']));
        $inv = $this->invoice();

        // Bypass the test helper (which refuses hidden actions) and hit the Livewire endpoints a hostile client would.
        Livewire::test(ListStudentFees::class)
            ->call('mountTableAction', 'cancel_invoice', (string) $inv->id)
            ->call('callMountedTableAction');

        $this->assertSame('unpaid', $inv->fresh()->status);
    }

    public function test_bursar_applies_a_discount_and_reverses_a_payment(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(roles: ['Bursar']));
        $inv = $this->invoice();

        Livewire::test(ListStudentFees::class)
            ->callTableAction('discount', $inv, ['discount' => 20000, 'note' => 'Staff child'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('80000.00', $inv->fresh()->total);

        $p = app(FeeService::class)->recordOfflinePayment($inv, 80000, 'cash', null);
        $this->assertSame('paid', $inv->fresh()->status);

        Livewire::test(ListFeePayments::class)
            ->callTableAction('reverse', $p, ['reason' => 'Wrong student'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('unpaid', $inv->fresh()->status);
    }

    public function test_generating_invoices_from_a_structure_through_the_screen(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(roles: ['Bursar']));
        [$class] = $this->classWithStudents(['Ada Obi', 'Bola Ade', 'Chidi Eze']);
        $structure = FeeStructure::create(['name' => 'JSS1 T1', 'session' => '2026/2027', 'term' => 'First Term', 'school_class_id' => $class->id, 'allow_installments' => true]);
        $structure->items()->create(['name' => 'Tuition', 'amount' => 50000]);

        Livewire::test(ListFeeStructures::class)->callTableAction('generate', $structure, ['class_id' => $class->id])->assertHasNoTableActionErrors();
        Livewire::test(ListFeeStructures::class)->callTableAction('generate', $structure, ['class_id' => $class->id]); // again

        $this->assertSame(3, StudentFee::count());
    }

    public function test_creating_a_single_invoice_through_the_form(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->staff(roles: ['Bursar']));
        [, $s] = $this->classWithStudents(['Ada Obi']);

        $undo = \Filament\Forms\Components\Repeater::fake();
        Livewire::test(CreateStudentFee::class)
            ->fillForm(['user_id' => $s[0]->id, 'title' => 'Excursion', 'allow_installments' => false, 'items' => [['name' => 'Trip', 'amount' => 7500], ['name' => 'Lunch', 'amount' => 2500]]])
            ->call('create')->assertHasNoFormErrors();
        $undo();

        $inv = StudentFee::firstOrFail();
        $this->assertSame('10000.00', $inv->total);
        $this->assertFalse($inv->allow_installments);
        $this->assertSame('Ada Obi', $inv->student_name);
    }

    public function test_exports_download_for_authorised_staff_only(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $inv = $this->invoice();
        app(FeeService::class)->recordOfflinePayment($inv, 10000, 'cash', null);

        $this->actingAs($this->staff(['fee_payments.view']));
        Livewire::test(ListFeePayments::class)->assertTableActionHidden('export');

        $this->actingAs($this->staff(['fee_payments.view', 'fee_payments.export']));
        Livewire::test(ListFeePayments::class)->callTableAction('export')->assertFileDownloaded();
    }
}
