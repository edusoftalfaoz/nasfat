<?php

namespace App\Filament\Actions;

use App\Models\ResultRoot;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Support\Results\ResultTemplate;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Get;
use Filament\Notifications\Notification;

/**
 * Shared by the Result Root table, the Result Uploads list and the upload form,
 * so every place that offers "Download template" behaves identically.
 */
class ResultTemplateDownload
{
    public static function allowed(): bool
    {
        return (bool) auth()->user()?->hasPermission('result_uploads.download_template');
    }

    /** @param ResultRoot|null $root when given (row action on the Result Root table) the root picker is hidden */
    public static function form(?ResultRoot $root = null): array
    {
        return [
            Select::make('result_root_id')
                ->label('Result Root')
                ->options(fn () => ResultRoot::orderByDesc('created_at')->pluck('name', 'id'))
                ->default($root?->id)
                ->hidden($root !== null)
                ->required()
                ->live()
                ->searchable(),

            Select::make('class_id')
                ->label('Class')
                ->helperText('The template is pre-filled with the names of this class\'s students.')
                ->options(function (Get $get) use ($root) {
                    $rootModel = $root ?? ResultRoot::find($get('result_root_id'));
                    $classes = SchoolClass::orderBy('name')->get();

                    // Prefer classes that belong to the result root's branches; fall back to every class.
                    if ($rootModel && ! empty($rootModel->branch_ids)) {
                        $inBranch = $classes->filter(fn ($c) => array_intersect(array_map('strval', $c->branch_ids ?? []), array_map('strval', $rootModel->branch_ids)));
                        $classes = $inBranch->isNotEmpty() ? $inBranch : $classes;
                    }

                    return $classes->pluck('name', 'id');
                })
                ->required()
                ->searchable(),

            Select::make('subject_id')
                ->label('Subject (optional)')
                ->helperText('Only used to name the file. You choose the subject again when uploading.')
                ->options(fn () => Subject::orderBy('name')->pluck('name', 'id'))
                ->searchable(),

            Radio::make('format')
                ->label('File type')
                ->options(['xlsx' => 'Excel (.xlsx) — recommended', 'csv' => 'CSV (.csv)'])
                ->default('xlsx')
                ->inline()
                ->required(),
        ];
    }

    /** @return \Symfony\Component\HttpFoundation\StreamedResponse|null */
    public static function handle(array $data, ?ResultRoot $root = null)
    {
        $root ??= ResultRoot::find($data['result_root_id'] ?? null);
        $class = SchoolClass::find($data['class_id'] ?? null);

        if (! $root || ! $class) {
            Notification::make()->danger()->title('Choose a result root and a class first.')->send();

            return null;
        }

        if (empty($root->exam_score_columns)) {
            Notification::make()->danger()->title('This result root has no score columns')->body('Add them under Result Root → Edit → Exam Score Columns, then download again.')->send();

            return null;
        }

        return (new ResultTemplate())->download($root, $class, Subject::find($data['subject_id'] ?? null), $data['format'] ?? 'xlsx');
    }
}
