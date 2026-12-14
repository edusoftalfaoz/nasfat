<?php

namespace Tests\Feature;

use App\Services\ResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

/** Results produced by the new importer must still flow through the existing report-card pages. */
class ReportCardCompatibilityTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    public function test_imported_results_appear_on_the_existing_report_card_and_student_download(): void
    {
        $this->seedPermissions();
        Storage::fake('local');
        [$class, $s] = $this->classWithStudents(['Ada Obi', 'Bola Ade']);
        $root = $this->resultRoot();
        $maths = $this->subject('Mathematics');

        Storage::disk('local')->put('result_uploads/m.csv', "Student_ID,Student_Name,Reg_No,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},Ada Obi,REG/001,19,18,57\n{$s[1]->id},Bola Ade,REG/002,10,10,31\n");
        app(ResultService::class)->importFile('result_uploads/m.csv', $root->id, $class->id, $maths->id, null);

        $staff = $this->staff(['report_cards.view', 'report_cards.download']);
        $page = $this->actingAs($staff)->get(route('report-cards.show', $root));
        $page->assertOk()->assertSee('Mathematics')->assertSee('Ada Obi')->assertSee('94');

        $this->actingAs($staff)->get(route('download-report-cards', $root->id))->assertOk();

        // a student downloading their own result
        $this->actingAs($s[0])->get(route('download.result', $root->id))->assertOk();
    }
}
