<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\FeeStructureResource\Pages;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Services\FeeException;
use App\Services\FeeService;
use App\Support\Money;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class FeeStructureResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'fee_structures';

    protected static ?string $model = FeeStructure::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Fees';

    protected static ?string $navigationLabel = 'Fee Structures';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Fee structure')
                ->description('A reusable price list for a class and term. Generate invoices from it to bill every student at once.')
                ->schema([
                    Forms\Components\TextInput::make('name')->required()->maxLength(150)->placeholder('JSS 1 — First Term fees'),
                    Forms\Components\Select::make('school_class_id')->label('Class')->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id'))->searchable()
                        ->helperText('Leave empty if you will pick the class when generating invoices.'),
                    Forms\Components\TextInput::make('session')->required()->maxLength(20)->placeholder('2026/2027'),
                    Forms\Components\TextInput::make('term')->required()->maxLength(40)->placeholder('First Term'),
                    Forms\Components\DatePicker::make('due_date'),
                    Forms\Components\Toggle::make('is_active')->default(true),
                ])->columns(3),

            Forms\Components\Section::make('Instalments')->schema([
                Forms\Components\Toggle::make('allow_installments')->label('Allow part-payment (instalments)')->default(true)->live(),
                Forms\Components\TextInput::make('min_installment')->label('Smallest part-payment (₦)')->numeric()->prefix('₦')->default(0)->minValue(0)
                    ->visible(fn (Forms\Get $get) => $get('allow_installments'))
                    ->helperText('0 = any amount. Students can always pay off the final remaining balance.'),
            ])->columns(2),

            Forms\Components\Section::make('Fee items')->schema([
                Forms\Components\Repeater::make('items')->relationship('items')->hiddenLabel()->minItems(1)->defaultItems(1)->addActionLabel('Add item')
                    ->schema([
                        Forms\Components\TextInput::make('name')->required()->maxLength(150)->placeholder('Tuition'),
                        Forms\Components\TextInput::make('amount')->required()->numeric()->prefix('₦')->minValue(0.01),
                    ])->columns(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['schoolClass', 'items'])->withCount('invoices'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold')->description(fn (FeeStructure $r) => trim("{$r->session} · {$r->term}")),
                Tables\Columns\TextColumn::make('schoolClass.name')->label('Class')->placeholder('Any'),
                Tables\Columns\TextColumn::make('total')->state(fn (FeeStructure $r) => Money::format($r->total())),
                Tables\Columns\IconColumn::make('allow_installments')->label('Instalments')->boolean(),
                Tables\Columns\TextColumn::make('invoices_count')->label('Invoices')->badge(),
                Tables\Columns\TextColumn::make('due_date')->date()->placeholder('—'),
                Tables\Columns\IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->actions([
                Tables\Actions\Action::make('generate')
                    ->label('Generate invoices')
                    ->icon('heroicon-o-bolt')
                    ->color('success')
                    ->visible(fn () => auth()->user()?->hasPermission('fee_structures.generate_invoices') && auth()->user()->hasPermission('fee_invoices.create'))
                    ->modalDescription('Creates one invoice per student in the class. Students who already have an invoice from this structure are skipped, so it is safe to run again after new admissions.')
                    ->form(fn (FeeStructure $record) => [
                        Forms\Components\Select::make('class_id')->label('Class')->required()->default($record->school_class_id)
                            ->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id'))->searchable(),
                    ])
                    ->action(function (FeeStructure $record, array $data) {
                        try {
                            $r = app(FeeService::class)->generateForStructure($record, (int) $data['class_id'], auth()->id());
                            Notification::make()->success()->title("{$r['created']} invoice(s) created")->body($r['skipped'] ? "{$r['skipped']} student(s) already had one." : null)->send();
                        } catch (FeeException $e) {
                            Notification::make()->danger()->title('Nothing generated')->body($e->getMessage())->send();
                        }
                    }),
                Tables\Actions\EditAction::make(),
                // Invoices keep their own copy of the items, so deleting a template never changes a bill.
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFeeStructures::route('/'),
            'create' => Pages\CreateFeeStructure::route('/create'),
            'edit' => Pages\EditFeeStructure::route('/{record}/edit'),
        ];
    }
}
