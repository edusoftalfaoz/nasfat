<?php

namespace App\Services;

use App\Models\ResultRoot;
use App\Models\ResultUpload;
use App\Support\Results\ClassRoster;
use App\Support\Results\ResultCalculator;
use App\Support\Results\ResultImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Saves results coming from either a CSV/Excel file or the manual entry screen.
 * Exactly one ResultUpload exists per (result root, class, subject): saving again replaces it.
 */
class ResultService
{
    public const DISK = 'local';

    public function __construct(
        private readonly ResultImporter $importer = new ResultImporter(),
        private readonly ResultCalculator $calculator = new ResultCalculator(),
    ) {}

    /**
     * @param  string  $storedPath  path relative to the "local" disk (where Filament's FileUpload put it)
     * @return array{upload: ResultUpload, students: int, missing: string[], ignored_columns: string[], replaced: bool}
     *
     * @throws \App\Support\Results\ResultImportException
     */
    public function importFile(string $storedPath, int $rootId, int $classId, int $subjectId, ?int $userId): array
    {
        $root = ResultRoot::with('gradingSystem')->findOrFail($rootId);
        $absolute = Storage::disk(self::DISK)->path($storedPath);

        $result = $this->importer->import($absolute, $root, $classId);

        [$upload, $replaced] = $this->persist($rootId, $classId, $subjectId, 'csv', $storedPath, $result['items'], $userId);

        return ['upload' => $upload, 'replaced' => $replaced] + array_intersect_key($result, array_flip(['students', 'missing', 'ignored_columns']));
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $entered  studentId => [columnKey => score]
     */
    public function saveManual(int $rootId, int $classId, int $subjectId, array $entered, ?int $userId): ResultUpload
    {
        $root = ResultRoot::with('gradingSystem')->findOrFail($rootId);
        $columns = $root->exam_score_columns ?? [];
        $allowed = ClassRoster::forClass($classId)->pluck('id')->all();

        $scores = [];
        foreach ($entered as $studentId => $row) {
            if (! in_array((int) $studentId, $allowed, true)) {
                continue; // never accept scores for someone outside the class
            }
            foreach ($columns as $column) {
                $key = ResultCalculator::columnKey($column);
                $max = (float) ($column['overall_score'] ?? 0);
                $value = is_numeric($row[$key] ?? null) ? (float) $row[$key] : 0.0;
                $scores[(int) $studentId][$key] = min(max($value, 0.0), $max);
            }
        }

        $items = $this->calculator->compute($scores, $columns, $root->gradingSystem?->grading_system ?? []);

        return $this->persist($rootId, $classId, $subjectId, 'manual', null, $items, $userId)[0];
    }

    /** @return array{0: ResultUpload, 1: bool} [record, replacedExisting] */
    private function persist(int $rootId, int $classId, int $subjectId, string $type, ?string $file, array $items, ?int $userId): array
    {
        return DB::transaction(function () use ($rootId, $classId, $subjectId, $type, $file, $items, $userId) {
            $keys = ['result_root_id' => $rootId, 'class_id' => $classId, 'subject_id' => $subjectId];

            $existing = ResultUpload::where($keys)->orderBy('id')->get();
            $record = $existing->first();

            // Historic data may contain duplicates for the same subject; keep one so report cards don't double-count.
            $existing->skip(1)->each->delete();

            if ($record) {
                $record->fill([
                    'entry_type' => $type,
                    'file_path' => $file,
                    'card_items' => $items,
                    'updated_by' => $userId,
                ])->save();
            } else {
                $record = ResultUpload::create($keys + [
                    'entry_type' => $type,
                    'file_path' => $file,
                    'card_items' => $items,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }

            return [$record, (bool) $existing->count()];
        });
    }
}
