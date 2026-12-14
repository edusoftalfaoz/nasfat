<?php

namespace App\Filament\Resources\ResultUploadResource\Pages;

use App\Filament\Resources\ResultUploadResource;
use App\Models\ResultRoot;
use App\Models\ResultUpload;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\ResultService;
use App\Support\Results\ClassRoster;
use App\Support\Results\ResultCalculator;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;

class ManualEntry extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = ResultUploadResource::class;

    protected static string $view = 'filament.resources.result-upload-resource.pages.manual-entry';

    protected static ?string $title = 'Manual Result Entry';

    public ?array $data = [];

    /** @var array<int, array{id:int,name:string,reg:string}> */
    public array $students = [];

    /** @var array<int, array{key:string,label:string,max:float}> */
    public array $columns = [];

    /** @var array<int|string, array<int, string|float|null>> studentId => [columnIndex => score] */
    public array $scores = [];

    public bool $loaded = false;

    public static function canAccess(array $parameters = []): bool
    {
        return (bool) auth()->user()?->hasPermission('result_uploads.manual_entry');
    }

    public function mount(): void
    {
        $this->form->fill([
            'result_root_id' => request('result_root_id'),
            'class_id' => request('class_id'),
            'subject_id' => request('subject_id'),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Section::make('Which result are you entering?')->schema([
                Select::make('result_root_id')->label('Result Root')->required()->searchable()
                    ->options(fn () => ResultRoot::orderByDesc('created_at')->pluck('name', 'id'))
                    ->afterStateUpdated(fn () => $this->reset('loaded', 'students', 'columns', 'scores')),
                Select::make('class_id')->label('Class')->required()->searchable()
                    ->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id'))
                    ->afterStateUpdated(fn () => $this->reset('loaded', 'students', 'columns', 'scores')),
                Select::make('subject_id')->label('Subject')->required()->searchable()
                    ->options(fn () => Subject::orderBy('name')->pluck('name', 'id'))
                    ->afterStateUpdated(fn () => $this->reset('loaded', 'students', 'columns', 'scores')),
            ])->columns(3),
        ]);
    }

    public function loadStudents(): void
    {
        $data = $this->form->getState();

        $root = ResultRoot::find($data['result_root_id']);
        $roster = ClassRoster::forClass((int) $data['class_id']);

        $this->columns = collect($root?->exam_score_columns ?? [])->map(fn ($c) => [
            'key' => ResultCalculator::columnKey($c),
            'label' => $c['label'] ?? '',
            'max' => (float) ($c['overall_score'] ?? 0),
        ])->values()->all();

        if ($this->columns === []) {
            Notification::make()->danger()->title('This result root has no score columns yet.')->send();

            return;
        }

        $existing = ResultUpload::where([
            'result_root_id' => $data['result_root_id'],
            'class_id' => $data['class_id'],
            'subject_id' => $data['subject_id'],
        ])->first()?->items() ?? [];

        $this->students = $roster->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'reg' => (string) ($u->student?->roll_number ?? '')])->values()->all();

        $this->scores = [];
        foreach ($this->students as $s) {
            foreach ($this->columns as $i => $col) {
                $v = $existing[$s['id']]['scores'][$col['key']] ?? null;
                $this->scores[$s['id']][$i] = $v === null ? '' : $v;
            }
        }

        $this->loaded = true;

        if ($this->students === []) {
            Notification::make()->warning()->title('No students found in this class.')->send();
        }
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $entered = [];

        foreach ($this->scores as $studentId => $row) {
            foreach ($this->columns as $i => $col) {
                $value = $row[$i] ?? '';
                if ($value !== '' && $value !== null && (! is_numeric($value) || $value < 0 || $value > $col['max'])) {
                    Notification::make()->danger()->title('Invalid score')
                        ->body("\"{$col['label']}\" must be a number from 0 to " . ResultCalculator::fmt($col['max']) . '.')->send();

                    return;
                }
                $entered[$studentId][$col['key']] = $value;
            }
        }

        app(ResultService::class)->saveManual(
            (int) $data['result_root_id'], (int) $data['class_id'], (int) $data['subject_id'], $entered, auth()->id()
        );

        Notification::make()->success()->title('Results saved')->body('Totals, grades and positions have been calculated.')->send();
    }
}
