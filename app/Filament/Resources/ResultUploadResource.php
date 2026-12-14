<?php

namespace App\Filament\Resources;

use App\Filament\Actions\ResultTemplateDownload;
use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\ResultUploadResource\Pages;
use App\Models\ResultRoot;
use App\Models\ResultUpload;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\ResultService;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class ResultUploadResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'result_uploads';

    protected static ?string $model = ResultUpload::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-on-square-stack';

    protected static ?string $navigationGroup = 'Examinations';

    protected static ?string $navigationLabel = 'Result Uploads';

    /** Everything a browser may report for CSV / Excel / OpenDocument. The real check is done on the file's contents. */
    public const ACCEPTED_TYPES = [
        'text/csv', 'text/plain', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.spreadsheet',
        'application/zip', 'application/x-zip-compressed', 'application/octet-stream',
    ];

    public static function form(Form $form): Form
    {
        $isEdit = fn (string $operation) => $operation === 'edit';

        return $form->schema([
            Section::make('Result Details')->schema([
                Select::make('result_root_id')
                    ->label('Result Root')
                    ->required()
                    ->options(fn () => ResultRoot::orderByDesc('created_at')->pluck('name', 'id'))
                    ->live()
                    ->searchable()
                    ->disabled($isEdit)->dehydrated(),

                Select::make('class_id')
                    ->label('Class')
                    ->required()
                    ->searchable()
                    ->options(function (Get $get) {
                        $classes = SchoolClass::whereNotNull('name')->orderBy('name')->get();
                        $root = ResultRoot::find($get('result_root_id'));
                        if ($root && ! empty($root->branch_ids)) {
                            $inBranch = $classes->filter(fn ($c) => array_intersect(array_map('strval', $c->branch_ids ?? []), array_map('strval', $root->branch_ids)));
                            $classes = $inBranch->isNotEmpty() ? $inBranch : $classes;
                        }

                        return $classes->pluck('name', 'id');
                    })
                    ->disabled($isEdit)->dehydrated(),

                Select::make('subject_id')
                    ->label('Subject')
                    ->required()
                    ->searchable()
                    ->options(fn () => Subject::orderBy('name')->pluck('name', 'id'))
                    ->disabled($isEdit)->dehydrated(),
            ])->columns(3),

            Section::make('Scores file')->schema([
                Placeholder::make('how')
                    ->hiddenLabel()
                    ->content(new HtmlString(
                        'Upload the filled-in <strong>Excel (.xlsx)</strong> or <strong>CSV</strong> sheet. '
                        . 'Use <em>Download template</em> (top right) to get a sheet pre-filled with the class list. '
                        . 'If a result already exists for this root, class and subject, it is <strong>replaced</strong>.'
                    )),
                FileUpload::make('file_path')
                    ->label('Excel or CSV file')
                    ->disk(ResultService::DISK)
                    ->directory('result_uploads')
                    ->visibility('private')
                    ->acceptedFileTypes(self::ACCEPTED_TYPES)
                    ->maxSize(5120)
                    ->helperText('.xlsx, .ods or .csv up to 5 MB. Old .xls files must be re-saved as .xlsx.')
                    ->required(fn (string $operation) => $operation === 'create'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['resultRoot', 'class', 'subject', 'creator']))
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                Tables\Actions\Action::make('download_template')
                    ->label('Download template')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->visible(fn () => ResultTemplateDownload::allowed())
                    ->modalHeading('Download a score-entry template')
                    ->modalSubmitActionLabel('Download')
                    ->form(ResultTemplateDownload::form())
                    ->action(fn (array $data) => ResultTemplateDownload::handle($data)),
                Tables\Actions\Action::make('manual_entry')
                    ->label('Manual Result Entry')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn () => auth()->user()?->hasPermission('result_uploads.manual_entry'))
                    ->url(fn () => static::getUrl('manual-entry')),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('resultRoot.name')->label('Result Root')->sortable(),
                Tables\Columns\TextColumn::make('class.name')->label('Class')->sortable(),
                Tables\Columns\TextColumn::make('subject.name')->label('Subject')->sortable(),
                Tables\Columns\TextColumn::make('entry_type')
                    ->label('Method')
                    ->badge()
                    ->state(fn (ResultUpload $r) => $r->methodLabel())
                    ->color(fn (string $state) => $state === 'MANUAL' ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('students')
                    ->label('Students')
                    ->state(fn (ResultUpload $r) => count($r->items())),
                Tables\Columns\TextColumn::make('creator.name')->label('Created By')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Last saved')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('entry_type')->label('Method')->options(['csv' => 'File upload', 'manual' => 'Manual entry']),
                Tables\Filters\SelectFilter::make('result_root_id')->label('Result Root')->options(fn () => ResultRoot::pluck('name', 'id')),
                Tables\Filters\SelectFilter::make('class_id')->label('Class')->options(fn () => SchoolClass::pluck('name', 'id')),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->label(fn (ResultUpload $r) => $r->entry_type === 'manual' ? 'Open' : 'Replace file'),
                Tables\Actions\DeleteAction::make(),
                Tables\Actions\Action::make('view_results')
                    ->label('View')
                    ->icon('heroicon-o-eye')
                    ->visible(fn () => auth()->user()?->hasPermission('report_cards.view'))
                    ->url(fn (ResultUpload $r) => route('report-cards.show', ['record' => $r->result_root_id]))
                    ->openUrlInNewTab(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListResultUploads::route('/'),
            'create' => Pages\CreateResultUpload::route('/create'),
            'edit' => Pages\EditResultUpload::route('/{record}/edit'),
            'manual-entry' => Pages\ManualEntry::route('/manual-entry'),
        ];
    }
}
