<?php

namespace App\Support\Results;

use App\Models\ResultRoot;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Validates a CSV / Excel file against a result root + class and turns it into card_items.
 *
 * All-or-nothing: if ANY row has a problem nothing is imported, and every problem is reported with its
 * spreadsheet row number, so a teacher fixes the sheet once instead of discovering bad grades later.
 */
class ResultImporter
{
    private const ABSENT = ['abs', 'absent', '-', '--', 'n/a', 'na'];

    public function __construct(
        private readonly SpreadsheetReader $reader = new SpreadsheetReader(),
        private readonly ResultCalculator $calculator = new ResultCalculator(),
    ) {}

    /**
     * @return array{items: array, students: int, missing: string[], ignored_columns: string[]}
     *
     * @throws ResultImportException
     */
    public function import(string $path, ResultRoot $root, int $classId): array
    {
        $examColumns = $root->exam_score_columns ?? [];
        if ($examColumns === []) {
            throw new ResultImportException(["The result root \"{$root->name}\" has no score columns yet. Add them first (Result Root → Edit → Exam Score Columns)."]);
        }

        $grading = $root->gradingSystem?->grading_system ?? [];
        if ($grading === []) {
            throw new ResultImportException(["The result root \"{$root->name}\" has no grading system. Assign one first."]);
        }

        $rows = $this->reader->read($path);
        if (count($rows) < 2) {
            throw new ResultImportException(['The file has no student rows. Download the template, fill it in and upload it again.']);
        }

        $header = array_shift($rows);
        $map = $this->mapHeader($header['cells'], $examColumns);

        $roster = ClassRoster::forClass($classId);
        if ($roster->isEmpty()) {
            throw new ResultImportException(['This class has no students yet, so there is nothing to attach scores to.']);
        }
        $byId = $roster->keyBy('id');
        $byReg = $roster->filter(fn ($u) => filled($u->student?->roll_number))->keyBy(fn ($u) => $this->norm($u->student->roll_number));

        $errors = [];
        $scores = [];
        $seen = [];

        foreach ($rows as ['row' => $rowNo, 'cells' => $cells]) {
            $student = $this->resolveStudent($cells, $map, $byId, $byReg, $rowNo, $errors);
            if (! $student) {
                continue;
            }

            if (isset($seen[$student->id])) {
                $errors[] = "Row {$rowNo}: {$student->name} appears more than once (first on row {$seen[$student->id]}).";
                continue;
            }
            $seen[$student->id] = $rowNo;

            $rowScores = [];
            foreach ($map['scores'] as $key => $info) {
                $parsed = $this->parseScore($cells[$info['index']] ?? '');
                if ($parsed === null) {
                    $errors[] = "Row {$rowNo} ({$student->name}): \"{$key}\" has \"" . ($cells[$info['index']] ?? '') . '", which is not a number.';
                    continue;
                }
                if ($parsed < 0) {
                    $errors[] = "Row {$rowNo} ({$student->name}): \"{$key}\" is negative ({$parsed}).";
                    continue;
                }
                if ($parsed > $info['max']) {
                    $errors[] = "Row {$rowNo} ({$student->name}): \"{$key}\" is {$parsed}, above the maximum of " . ResultCalculator::fmt($info['max']) . '.';
                    continue;
                }
                $rowScores[$key] = $parsed;
            }
            $scores[$student->id] = $rowScores;
        }

        if ($errors) {
            throw new ResultImportException($errors, 'Nothing was imported because the file has ' . count($errors) . ' problem(s).');
        }

        if ($scores === []) {
            throw new ResultImportException(['No student rows could be read from the file.']);
        }

        $missing = $roster->reject(fn ($u) => isset($scores[$u->id]))->pluck('name')->values()->all();

        return [
            'items' => $this->calculator->compute($scores, $examColumns, $grading),
            'students' => count($scores),
            'missing' => $missing,
            'ignored_columns' => $map['ignored'],
        ];
    }

    /** @return array{id:?int, name:?int, reg:?int, scores:array<string,array{index:int,max:float}>, ignored:string[]} */
    private function mapHeader(array $cells, array $examColumns): array
    {
        $map = ['id' => null, 'name' => null, 'reg' => null, 'scores' => [], 'ignored' => []];
        $normalised = array_map(fn ($c) => $this->norm($c), $cells);
        $claimed = [];

        foreach ($normalised as $i => $n) {
            if ($map['id'] === null && in_array($n, ['studentid', 'id', 'studentno', 'userid'], true)) {
                $map['id'] = $i;
                $claimed[$i] = true;
            } elseif ($map['name'] === null && in_array($n, ['studentname', 'name', 'fullname'], true)) {
                $map['name'] = $i;
                $claimed[$i] = true;
            } elseif ($map['reg'] === null && in_array($n, ['regno', 'regnumber', 'registrationnumber', 'registrationno', 'rollnumber', 'rollno', 'admissionno', 'admissionnumber'], true)) {
                $map['reg'] = $i;
                $claimed[$i] = true;
            }
        }

        if ($map['id'] === null && $map['reg'] === null) {
            throw new ResultImportException(['The first row must contain a "Student_ID" column (or "Reg_No"). Use the downloaded template without renaming its headings.']);
        }

        $problems = [];
        foreach ($examColumns as $column) {
            $key = ResultCalculator::columnKey($column);
            $label = $this->norm($column['label'] ?? '');
            // Prefer the full heading "1st CA - 20"; tolerate someone shortening it to "1st CA".
            $index = array_search($this->norm($key), $normalised, true);
            if ($index === false || isset($claimed[$index])) {
                $index = $label !== '' ? array_search($label, $normalised, true) : false;
            }
            if ($index === false || isset($claimed[$index])) {
                $problems[] = "Column \"{$key}\" is missing from the file.";
                continue;
            }
            $claimed[$index] = true;
            $map['scores'][$key] = ['index' => (int) $index, 'max' => (float) ($column['overall_score'] ?? 0)];
        }

        if ($problems) {
            $problems[] = 'The headings must match the template for this result root exactly. Download a fresh template if unsure.';
            throw new ResultImportException($problems);
        }

        foreach ($cells as $i => $cell) {
            if (! isset($claimed[$i]) && $cell !== '') {
                $map['ignored'][] = $cell;
            }
        }

        return $map;
    }

    private function resolveStudent(array $cells, array $map, Collection $byId, Collection $byReg, int $rowNo, array &$errors): ?User
    {
        $idRaw = $map['id'] !== null ? ($cells[$map['id']] ?? '') : '';
        $regRaw = $map['reg'] !== null ? ($cells[$map['reg']] ?? '') : '';

        $student = null;
        if ($idRaw !== '') {
            if (! is_numeric($idRaw) || (float) $idRaw != (int) $idRaw) {
                $errors[] = "Row {$rowNo}: Student_ID \"{$idRaw}\" is not a valid ID.";

                return null;
            }
            $student = $byId->get((int) $idRaw);
            if (! $student) {
                $errors[] = "Row {$rowNo}: Student_ID {$idRaw} is not a student in this class.";

                return null;
            }
        } elseif ($regRaw !== '') {
            $student = $byReg->get($this->norm($regRaw));
            if (! $student) {
                $errors[] = "Row {$rowNo}: Reg_No \"{$regRaw}\" does not match any student in this class.";

                return null;
            }
        } else {
            // Row has scores but nobody to attach them to?
            $hasData = collect($cells)->filter(fn ($c) => $c !== '')->isNotEmpty();
            if ($hasData) {
                $errors[] = "Row {$rowNo}: has data but no Student_ID.";
            }

            return null;
        }

        // Guard against columns that were pasted / sorted independently: if a name is present it must be this student's.
        $nameRaw = $map['name'] !== null ? ($cells[$map['name']] ?? '') : '';
        if ($nameRaw !== '' && ! $this->sameName($nameRaw, $student->name)) {
            $errors[] = "Row {$rowNo}: Student_ID {$student->id} belongs to \"{$student->name}\" but the sheet says \"{$nameRaw}\". Don't edit or re-order the ID / Name columns separately.";

            return null;
        }

        return $student;
    }

    /** @return float|null null = not a number */
    private function parseScore(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '' || in_array(strtolower($raw), self::ABSENT, true)) {
            return 0.0;
        }
        if (! is_numeric($raw)) {
            return null;
        }

        return round((float) $raw, 2);
    }

    private function norm(?string $s): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $s)) ?? '';
    }

    /** Order-insensitive, case-insensitive ("Obi Ada" == "ada  obi"). */
    private function sameName(string $a, string $b): bool
    {
        $tokens = function (string $s) {
            $t = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            sort($t);

            return $t;
        };

        return $tokens($a) === $tokens($b);
    }
}
