<?php

namespace Tests\Feature;

use App\Models\ResultUpload;
use App\Services\ResultService;
use App\Support\Results\ResultCalculator;
use App\Support\Results\ResultImportException;
use App\Support\Results\ResultImporter;
use App\Support\Results\ResultTemplate;
use App\Support\Results\SpreadsheetReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\Support\SchoolFixtures;
use Tests\TestCase;

class ResultImportTest extends TestCase
{
    use RefreshDatabase, SchoolFixtures;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/ri_' . uniqid();
        mkdir($this->tmp);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tmp . '/*') ?: []);
        @rmdir($this->tmp);
        parent::tearDown();
    }

    private function xlsx(array $rows, string $name = 'scores.xlsx'): string
    {
        $path = "{$this->tmp}/{$name}";
        $w = new XlsxWriter();
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return $path;
    }

    private function csv(string $content, string $name = 'scores.csv'): string
    {
        file_put_contents($path = "{$this->tmp}/{$name}", $content);

        return $path;
    }

    private const HEAD = ['Student_ID', 'Student_Name', 'Reg_No', '1st CA - 20', '2nd CA - 20', 'Exam - 60'];

    // ---------------------------------------------------------------- template (feature 1)

    public function test_template_contains_every_student_with_id_name_and_reg_number_xlsx(): void
    {
        [$class, $students] = $this->classWithStudents();
        $root = $this->resultRoot();
        $t = new ResultTemplate();

        $path = "{$this->tmp}/t.xlsx";
        $t->writeXlsx($path, $t->headers($root), $t->rows($root, $class), $root, $class, null);

        $rows = (new SpreadsheetReader())->read($path);
        $this->assertSame(self::HEAD, $rows[0]['cells']);
        $this->assertCount(4, $rows); // header + 3 students
        $this->assertSame('Ada Obi', $rows[1]['cells'][1]);
        $this->assertSame((string) $students[0]->id, $rows[1]['cells'][0]);
        $this->assertSame('REG/001', $rows[1]['cells'][2]);
        $this->assertSame(['Ada Obi', 'Bola Ade', 'Chidi Eze'], array_map(fn ($r) => $r['cells'][1], array_slice($rows, 1)));
    }

    public function test_template_csv_has_names_and_utf8_bom_and_is_alphabetical(): void
    {
        [$class] = $this->classWithStudents(['Zainab Musa', 'Ọláwálé Ade', 'Aisha Bello']);
        $root = $this->resultRoot();
        $t = new ResultTemplate();

        $path = "{$this->tmp}/t.csv";
        $t->writeCsv($path, $t->headers($root), $t->rows($root, $class));

        $this->assertStringStartsWith("\xEF\xBB\xBF", file_get_contents($path));
        $rows = (new SpreadsheetReader())->read($path);
        $this->assertSame(['Aisha Bello', 'Zainab Musa', 'Ọláwálé Ade'], array_map(fn ($r) => $r['cells'][1], array_slice($rows, 1)));
    }

    public function test_template_download_endpoint_streams_a_file(): void
    {
        [$class] = $this->classWithStudents();
        $root = $this->resultRoot();

        $response = (new ResultTemplate())->download($root, $class, $this->subject(), 'xlsx');

        $this->assertStringContainsString('first_term_2026_jss_1a_mathematics_template.xlsx', $response->headers->get('content-disposition'));
    }

    public function test_template_only_lists_students_of_that_class(): void
    {
        [$classA] = $this->classWithStudents(['Ada Obi'], 'JSS 1A');
        [$classB] = $this->classWithStudents(['Bola Ade'], 'JSS 1B');
        $root = $this->resultRoot();

        $rows = (new ResultTemplate())->rows($root, $classB);
        $this->assertCount(1, $rows);
        $this->assertSame('Bola Ade', $rows[0][1]);
    }

    // ---------------------------------------------------------------- upload CSV + Excel (feature 2)

    public function test_it_imports_an_excel_file(): void
    {
        [$class, $s] = $this->classWithStudents();
        $root = $this->resultRoot();

        $path = $this->xlsx([
            self::HEAD,
            [$s[0]->id, 'Ada Obi', 'REG/001', 18, 17.5, 55],
            [$s[1]->id, 'Bola Ade', 'REG/002', 10, 12, 40],
            [$s[2]->id, 'Chidi Eze', 'REG/003', 5, 6, 20],
        ]);

        $r = (new ResultImporter())->import($path, $root, $class->id);

        $this->assertSame(3, $r['students']);
        $ada = $r['items'][$s[0]->id];
        $this->assertSame(90.5, $ada['total']);
        $this->assertSame('A', $ada['grade']);
        $this->assertSame('1st', $ada['position']);
        $this->assertSame('17.5', $ada['scores']['2nd CA - 20']);
        $this->assertSame('B', $r['items'][$s[1]->id]['grade']); // 62 -> B
        $this->assertSame(62, $r['items'][$s[1]->id]['total']);
        $this->assertSame('3rd', $r['items'][$s[2]->id]['position']);
        $this->assertSame(31, $r['items'][$s[2]->id]['lowest']);
    }

    public function test_it_imports_a_plain_csv_in_the_old_format_with_only_student_id(): void
    {
        [$class, $s] = $this->classWithStudents();
        $root = $this->resultRoot();

        $path = $this->csv("Student_ID,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},10,10,30\n{$s[1]->id},20,20,60\n");
        $r = (new ResultImporter())->import($path, $root, $class->id);

        $this->assertSame(50, $r['items'][$s[0]->id]['total']);
        $this->assertSame(100, $r['items'][$s[1]->id]['total']);
        $this->assertSame([$s[2]->name], $r['missing']); // Chidi wasn't in the file: reported, not an error
    }

    public function test_it_handles_semicolon_csv_and_windows_1252_encoding(): void
    {
        [$class, $s] = $this->classWithStudents(['José Núñez']);
        $root = $this->resultRoot();

        $content = "Student_ID;Student_Name;Reg_No;1st CA - 20;2nd CA - 20;Exam - 60\r\n{$s[0]->id};José Núñez;REG/001;15;15;45\r\n";
        $path = $this->csv(mb_convert_encoding($content, 'Windows-1252', 'UTF-8'));

        $r = (new ResultImporter())->import($path, $root, $class->id);
        $this->assertSame(75, $r['items'][$s[0]->id]['total']);
    }

    public function test_format_is_detected_by_content_not_extension(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $xlsxNamedCsv = $this->xlsx([self::HEAD, [$s[0]->id, 'Ada Obi', '', 1, 1, 1]], 'oops.csv');
        $this->assertSame(3, (new ResultImporter())->import($xlsxNamedCsv, $root, $class->id)['items'][$s[0]->id]['total']);
    }

    public function test_blank_and_abs_scores_count_as_zero(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $path = $this->csv("Student_ID,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},,ABS,30\n");
        $this->assertSame(30, (new ResultImporter())->import($path, $root, $class->id)['items'][$s[0]->id]['total']);
    }

    public function test_shortened_headings_without_the_max_are_tolerated(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $path = $this->csv("student id,1st CA,2nd CA,Exam\n{$s[0]->id},1,2,3\n");
        $this->assertSame(6, (new ResultImporter())->import($path, $root, $class->id)['items'][$s[0]->id]['total']);
    }

    public function test_every_problem_is_reported_and_nothing_is_imported(): void
    {
        [$class, $s] = $this->classWithStudents();
        $root = $this->resultRoot();

        $path = $this->csv(implode("\n", [
            'Student_ID,Student_Name,Reg_No,1st CA - 20,2nd CA - 20,Exam - 60',
            "{$s[0]->id},Ada Obi,REG/001,25,10,10",        // over max
            "999,Nobody,REG/9,1,1,1",                      // not in class
            "{$s[1]->id},Someone Else,REG/002,1,1,1",       // name mismatch
            "{$s[2]->id},Chidi Eze,REG/003,abc,1,1",        // not a number
            "{$s[2]->id},Chidi Eze,REG/003,1,1,1",          // duplicate
            "{$s[0]->id},Ada Obi,REG/001,-5,1,1",           // negative + duplicate
        ]));

        try {
            (new ResultImporter())->import($path, $root, $class->id);
            $this->fail('Expected ResultImportException');
        } catch (ResultImportException $e) {
            $text = implode("\n", $e->errors);
            $this->assertStringContainsString('Row 2 (Ada Obi): "1st CA - 20" is 25, above the maximum of 20', $text);
            $this->assertStringContainsString('Row 3: Student_ID 999 is not a student in this class', $text);
            $this->assertStringContainsString('Row 4: Student_ID ' . $s[1]->id . ' belongs to "Bola Ade"', $text);
            $this->assertStringContainsString('"1st CA - 20" has "abc"', $text);
            $this->assertStringContainsString('appears more than once', $text);
        }

        $this->assertSame(0, ResultUpload::count());
    }

    public function test_missing_score_column_is_explained(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();

        $path = $this->csv("Student_ID,1st CA - 20,Exam - 60\n{$s[0]->id},1,1\n");
        try {
            (new ResultImporter())->import($path, $root, $class->id);
            $this->fail('Expected exception');
        } catch (ResultImportException $e) {
            $this->assertStringContainsString('Column "2nd CA - 20" is missing', $e->errors[0]);
        }
    }

    public function test_legacy_xls_pdf_and_empty_files_are_rejected_with_helpful_messages(): void
    {
        [$class] = $this->classWithStudents();
        $root = $this->resultRoot();

        $cases = [
            ['old.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1rest", ['.xls', '.xlsx']],
            ['a.pdf', '%PDF-1.4 junk', ['PDF']],
            ['empty.csv', '', ['no student rows']],
            ['junk.xlsx', "PK\x03\x04 not really a zip", ['archive']],
        ];

        foreach ($cases as [$name, $content, $expected]) {
            try {
                (new ResultImporter())->import($this->csv($content, $name), $root, $class->id);
                $this->fail("{$name} should have been rejected");
            } catch (ResultImportException $e) {
                foreach ($expected as $needle) {
                    $this->assertStringContainsStringIgnoringCase($needle, $e->errors[0], $name);
                }
            }
        }
    }

    // ---------------------------------------------------------------- persistence

    public function test_importing_again_replaces_instead_of_duplicating(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi']);
        $root = $this->resultRoot();
        $subject = $this->subject();
        $svc = app(ResultService::class);

        Storage::disk('local')->put('result_uploads/a.csv', "Student_ID,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},1,1,1\n");
        $first = $svc->importFile('result_uploads/a.csv', $root->id, $class->id, $subject->id, null);
        $this->assertFalse($first['replaced']);

        Storage::disk('local')->put('result_uploads/b.csv', "Student_ID,1st CA - 20,2nd CA - 20,Exam - 60\n{$s[0]->id},20,20,60\n");
        $second = $svc->importFile('result_uploads/b.csv', $root->id, $class->id, $subject->id, null);

        $this->assertTrue($second['replaced']);
        $this->assertSame(1, ResultUpload::count());
        $this->assertSame(100, ResultUpload::first()->items()[$s[0]->id]['total']);
        $this->assertSame('CSV', ResultUpload::first()->methodLabel());
    }

    public function test_manual_entry_uses_the_same_calculation_and_ignores_outsiders(): void
    {
        [$class, $s] = $this->classWithStudents(['Ada Obi', 'Bola Ade']);
        [, $other] = $this->classWithStudents(['Outsider'], 'JSS 2A');
        $root = $this->resultRoot();

        $upload = app(ResultService::class)->saveManual($root->id, $class->id, $this->subject()->id, [
            $s[0]->id => ['1st CA - 20' => '19', '2nd CA - 20' => '50', 'Exam - 60' => '60'], // 50 clamps to max 20
            $s[1]->id => ['1st CA - 20' => '', '2nd CA - 20' => '', 'Exam - 60' => ''],
            $other[0]->id => ['1st CA - 20' => '20', '2nd CA - 20' => '20', 'Exam - 60' => '60'],
        ], null);

        $items = $upload->items();
        $this->assertCount(2, $items);
        $this->assertSame(99, $items[$s[0]->id]['total']);
        $this->assertSame('1st', $items[$s[0]->id]['position']);
        $this->assertSame(0, $items[$s[1]->id]['total']);
        $this->assertSame('MANUAL', $upload->methodLabel());
    }

    // ---------------------------------------------------------------- calculator

    public function test_positions_use_standard_competition_ranking(): void
    {
        $p = (new ResultCalculator())->positions([1 => 90.0, 2 => 90.0, 3 => 90.0, 4 => 80.0]);
        $this->assertSame([1 => 1, 2 => 1, 3 => 1, 4 => 4], $p);
    }

    public function test_decimal_totals_fall_in_the_right_grade_band_and_ordinals_are_right(): void
    {
        $c = new ResultCalculator();
        $rules = [
            ['min_score' => 70, 'max_score' => 100, 'grade' => 'A', 'remark' => 'x'],
            ['min_score' => 60, 'max_score' => 69, 'grade' => 'B', 'remark' => 'y'],
        ];
        $this->assertSame('B', $c->grade(69.5, $rules)['grade']);
        $this->assertSame('F', $c->grade(12, $rules)['grade']);
        $this->assertSame(['11th', '12th', '13th', '21st', '22nd', '23rd', '101st'], array_map([ResultCalculator::class, 'ordinal'], [11, 12, 13, 21, 22, 23, 101]));
    }
}
