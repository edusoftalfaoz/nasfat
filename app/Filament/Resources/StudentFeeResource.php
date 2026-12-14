<?php

namespace App\Filament\Resources;

use App\Filament\Actions\FeeActions;
use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\StudentFeeResource\Pages;
use App\Filament\Resources\StudentFeeResource\RelationManagers\PaymentsRelationManager;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use App\Support\FeeExport;
use App\Support\Money;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentFeeResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'fee_invoices';

    protected static ?string $model = StudentFee::class;

    protected static ?string $slug = 'student-fees';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Fees';

    protected static ?string $navigationLabel = 'Student Fees';

    protected static ?string $modelLabel = 'fee invoice';

    protected static ?int $navigationSort = 1;

    public static function canEdit($record): bool
    {
        return false; // amounts are changed through discounts / payments, which are recorded and auditable
    }

    public static function canDelete($record): bool
    {
        return false; // invoices are cancelled, never erased
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Bill a student')->schema([
                Forms\Components\Select::make('user_id')->label('Student')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => User::whereHas('student')
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhereHas('student', fn ($s) => $s->where('roll_number', 'like', "%{$search}%")))
                        ->orderBy('name')->limit(30)->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->name} ({$u->student->roll_number})"]))
                    ->getOptionLabelUsing(fn ($value) => optional(User::find($value))->name),
                Forms\Components\TextInput::make('title')->required()->maxLength(150)->placeholder('First Term fees'),
                Forms\Components\TextInput::make('session')->maxLength(20)->placeholder('2026/2027'),
                Forms\Components\TextInput::make('term')->maxLength(40)->placeholder('First Term'),
                Forms\Components\DatePicker::make('due_date'),
                Forms\Components\Toggle::make('allow_installments')->label('Allow part-payment')->default(true)->live(),
                Forms\Components\TextInput::make('min_installment')->label('Smallest part-payment (₦)')->numeric()->default(0)->minValue(0)
                    ->visible(fn (Forms\Get $get) => $get('allow_installments')),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(2),
            Forms\Components\Section::make('Fee items')->schema([
                Forms\Components\Repeater::make('items')->hiddenLabel()->minItems(1)->defaultItems(1)->addActionLabel('Add item')
                    ->schema([
                        Forms\Components\TextInput::make('name')->required()->maxLength(150),
                        Forms\Components\TextInput::make('amount')->required()->numeric()->prefix('₦')->minValue(0.01),
                    ])->columns(2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Invoice')->searchable()->copyable()->toggleable(),
                Tables\Columns\TextColumn::make('student_name')->label('Student')->searchable()->weight('bold')->description(fn (StudentFee $r) => $r->class_name),
                Tables\Columns\TextColumn::make('title')->searchable()->description(fn (StudentFee $r) => trim("{$r->session} {$r->term}")),
                Tables\Columns\TextColumn::make('total')->money('NGN')->sortable(),
                Tables\Columns\TextColumn::make('amount_paid')->label('Paid')->money('NGN')->color('success')->sortable(),
                Tables\Columns\TextColumn::make('balance')->money('NGN')->weight('bold')
                    ->color(fn (StudentFee $r) => (float) $r->balance > 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state, StudentFee $r) => $r->isOverdue() ? 'Overdue' : ucfirst($state))
                    ->color(fn (StudentFee $r) => match (true) {
                        $r->status === 'paid' => 'success',
                        $r->status === 'cancelled' => 'gray',
                        $r->isOverdue() => 'danger',
                        $r->status === 'partial' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('due_date')->date()->sortable()->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['unpaid' => 'Unpaid', 'partial' => 'Part-paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'])->multiple(),
                Tables\Filters\SelectFilter::make('class_id')->label('Class')->options(fn () => SchoolClass::orderBy('name')->pluck('name', 'id')),
                Tables\Filters\SelectFilter::make('session')->options(fn () => StudentFee::whereNotNull('session')->distinct()->orderByDesc('session')->pluck('session', 'session')),
                Tables\Filters\SelectFilter::make('term')->options(fn () => StudentFee::whereNotNull('term')->distinct()->pluck('term', 'term')),
                Tables\Filters\Filter::make('overdue')->label('Overdue only')->toggle()
                    ->query(fn (Builder $query) => $query->outstanding()->whereDate('due_date', '<', today())),
            ])
            ->headerActions([
                Tables\Actions\Action::make('export_debtors')
                    ->label('Export outstanding (Excel)')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn () => auth()->user()?->hasPermission('fee_payments.export'))
                    ->action(function ($livewire) {
                        $rows = $livewire->getFilteredTableQuery()->outstanding()->orderBy('class_name')->orderBy('student_name')->get()->map(fn (StudentFee $r) => [
                            $r->student_name, $r->class_name, $r->invoice_no, $r->title, trim("{$r->session} {$r->term}"),
                            (float) $r->total, (float) $r->amount_paid, (float) $r->balance, optional($r->due_date)->format('Y-m-d'), $r->isOverdue() ? 'Yes' : 'No',
                        ]);

                        return FeeExport::xlsx('outstanding-fees-' . now()->format('Y-m-d') . '.xlsx',
                            ['Student', 'Class', 'Invoice', 'Fee', 'Term', 'Total', 'Paid', 'Balance', 'Due date', 'Overdue'], $rows);
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\ActionGroup::make([
                    FeeActions::recordPayment(Tables\Actions\Action::class),
                    FeeActions::discount(Tables\Actions\Action::class),
                    FeeActions::cancelInvoice(Tables\Actions\Action::class),
                ]),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make(fn (StudentFee $r) => "{$r->student_name} — {$r->title}")
                ->description(fn (StudentFee $r) => trim("Invoice {$r->invoice_no} · {$r->class_name} · {$r->session} {$r->term}"))
                ->schema([
                    TextEntry::make('subtotal')->money('NGN'),
                    TextEntry::make('discount')->money('NGN'),
                    TextEntry::make('total')->money('NGN')->weight('bold'),
                    TextEntry::make('amount_paid')->label('Paid')->money('NGN')->color('success'),
                    TextEntry::make('balance')->money('NGN')->weight('bold')->color(fn (StudentFee $r) => (float) $r->balance > 0 ? 'danger' : 'success'),
                    TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => ucfirst($state)),
                    TextEntry::make('due_date')->date()->placeholder('—'),
                    TextEntry::make('allow_installments')->label('Part-payment')->formatStateUsing(fn ($state, StudentFee $r) => $state ? ((float) $r->min_installment > 0 ? 'Allowed (min ' . Money::format($r->min_installment) . ')' : 'Allowed') : 'Not allowed'),
                    TextEntry::make('creator.name')->label('Created by')->placeholder('System'),
                ])->columns(3),
            Section::make('Items')->collapsible()->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('name')->hiddenLabel(),
                    TextEntry::make('amount')->money('NGN')->hiddenLabel()->alignEnd(),
                ])->columns(2),
                TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudentFees::route('/'),
            'create' => Pages\CreateStudentFee::route('/create'),
            'view' => Pages\ViewStudentFee::route('/{record}'),
        ];
    }
}
