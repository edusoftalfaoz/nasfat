<?php

namespace App\Support\Results;

use App\Models\ResultRoot;
use App\Models\SchoolClass;
use App\Models\Subject;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds the score-entry template for ONE class, pre-filled with every student's ID, name and reg. number,
 * so whoever records the scores can see who each row belongs to.
 *
 *   Student_ID | Student_Name | Reg_No | 1st CA - 20 | 2nd CA - 20 | Exam - 60
 */
class ResultTemplate
{
    public const ID = 'Student_ID';
    public const NAME = 'Student_Name';
    public const REG = 'Reg_No';

    /** @return string[] */
    public function headers(ResultRoot $root): array
    {
        $headers = [self::ID, self::NAME, self::REG];
        foreach ($root->exam_score_columns ?? [] as $column) {
            $headers[] = ResultCalculator::columnKey($column);
        }

        return $headers;
    }

    /** @return array<int, array<int, string|int>> data rows (students only) */
    public function rows(ResultRoot $root, SchoolClass $class): array
    {
        $blanks = array_fill(0, count($root->exam_score_columns ?? []), '');

        return ClassRoster::forClass($class->id)->map(
            fn ($u) => array_merge([$u->id, $u->name, $u->student?->roll_number ?? ''], $blanks)
        )->values()->all();
    }

    public function filename(ResultRoot $root, SchoolClass $class, ?Subject $subject, string $format): string
    {
        $parts = array_filter([$root->name, $class->name, $subject?->name, 'template']);

        return Str::slug(implode(' ', $parts), '_') . '.' . ($format === 'csv' ? 'csv' : 'xlsx');
    }

    public function download(ResultRoot $root, SchoolClass $class, ?Subject $subject = null, string $format = 'xlsx'): StreamedResponse
    {
        $headers = $this->headers($root);
        $rows = $this->rows($root, $class);
        $filename = $this->filename($root, $class, $subject, $format);

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $this->writeCsv('php://output', $headers, $rows);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->streamDownload(function () use ($headers, $rows, $root, $class, $subject) {
            $this->writeXlsx('php://output', $headers, $rows, $root, $class, $subject);
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Public so tests (and any future "email me the template") can write to a real file path. */
    public function writeCsv(string $target, array $headers, array $rows): void
    {
        // OpenSpout writes a UTF-8 BOM by default, so Excel shows accented names (Ọláwálé, Ñ…) correctly.
        $writer = new CsvWriter();
        $writer->openToFile($target);
        $writer->addRow(Row::fromValues($headers));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
    }

    public function writeXlsx(string $target, array $headers, array $rows, ResultRoot $root, SchoolClass $class, ?Subject $subject): void
    {
        $options = new XlsxOptions();
        $options->setColumnWidth(11, 1);
        $options->setColumnWidth(34, 2);
        $options->setColumnWidth(16, 3);
        for ($i = 4, $n = count($headers); $i <= $n; $i++) {
            $options->setColumnWidth(16, $i);
        }

        $writer = new XlsxWriter($options);
        $writer->openToFile($target);

        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Scores');
        $sheet->setSheetView((new SheetView())->setFreezeRow(2)->setFreezeColumn('C'));

        $head = (new Style())->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('C0392B')->setShouldWrapText();
        $locked = (new Style())->setBackgroundColor('F2F2F2');

        $writer->addRow(Row::fromValues($headers, $head));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row, $locked));
        }

        // Instructions live on a 2nd sheet: the importer only ever reads the first sheet.
        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');
        $lines = [
            ['Result template'],
            ['Result root', $root->name],
            ['Class', $class->name],
            ['Subject', $subject?->name ?? '(choose the subject when you upload)'],
            [''],
            ['HOW TO USE'],
            ['1. Type each student\'s scores in the matching column on the "Scores" sheet. The grey columns identify the student.'],
            ['2. Do NOT change Student_ID, Student_Name or Reg_No, and do not rename the column headings.'],
            ['3. Leave a score blank (or type ABS) if the student was absent; it counts as 0.'],
            ['4. A score cannot be higher than the maximum in its heading (e.g. "1st CA - 20" allows 0 to 20).'],
            ['5. Save as Excel (.xlsx) or CSV and upload it under Examinations → Result Uploads.'],
            [''],
            ['MAXIMUM SCORES'],
        ];
        foreach ($root->exam_score_columns ?? [] as $column) {
            $lines[] = [$column['label'] ?? '', ResultCalculator::fmt($column['overall_score'] ?? 0)];
        }
        foreach ($lines as $line) {
            $writer->addRow(Row::fromValues($line));
        }

        $writer->close();
    }
}
