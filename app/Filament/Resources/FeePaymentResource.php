<?php

namespace App\Filament\Resources;

use App\Filament\Actions\FeeActions;
use App\Filament\Concerns\AuthorizesByPermission;
use App\Filament\Resources\FeePaymentResource\Pages;
use App\Models\FeePayment;
use App\Support\FeeExport;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Read-only ledger of every payment, online and offline. */
class FeePaymentResource extends Resource
{
    use AuthorizesByPermission;

    protected static string $permissionGroup = 'fee_payments';

    protected static ?string $model = FeePayment::class;

    protected static ?string $slug = 'fee-payments';

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationGroup = 'Fees';

    protected static ?string $navigationLabel = 'Payments Ledger';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['invoice', 'recorder']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('paid_at')->label('Date')->dateTime('d M Y, H:i')->sortable()->placeholder('—'),
                Tables\Columns\TextColumn::make('receipt_no')->label('Receipt')->searchable()->placeholder('—')->copyable(),
                Tables\Columns\TextColumn::make('invoice.student_name')->label('Student')->searchable(query: fn (Builder $query, string $search) => $query->whereHas('invoice', fn ($i) => $i->where('student_name', 'like', "%{$search}%")))
                    ->description(fn (FeePayment $r) => $r->invoice?->class_name),
                Tables\Columns\TextColumn::make('invoice.title')->label('Fee'),
                Tables\Columns\TextColumn::make('amount')->money('NGN')->sortable()->summarize(Tables\Columns\Summarizers\Sum::make()->money('NGN')->label('Total')),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => FeePayment::METHODS[$state] ?? $state)->badge()->color('gray'),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'success' => 'success', 'pending' => 'warning', 'reversed' => 'gray', default => 'danger',
                }),
                Tables\Columns\TextColumn::make('reference')->searchable()->toggleable(isToggledHiddenByDefault: true)->copyable(),
                Tables\Columns\TextColumn::make('recorder.name')->label('Recorded by')->placeholder('Online')->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['success' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed', 'reversed' => 'Reversed'])->default('success'),
                Tables\Filters\SelectFilter::make('method')->options(FeePayment::METHODS)->multiple(),
                Tables\Filters\Filter::make('date')->form([
                    DatePicker::make('from'), DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '>=', $v))
                    ->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '<=', $v))),
            ])
            ->headerActions([
                Tables\Actions\Action::make('export')
                    ->label('Export (Excel)')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->visible(fn () => auth()->user()?->hasPermission('fee_payments.export'))
                    ->action(function ($livewire) {
                        $rows = $livewire->getFilteredTableQuery()->reorder('id')->get()->map(fn (FeePayment $p) => [
                            optional($p->paid_at)->format('Y-m-d H:i'), $p->receipt_no, $p->invoice?->student_name, $p->invoice?->class_name,
                            $p->invoice?->title, (float) $p->amount, FeePayment::METHODS[$p->method] ?? $p->method, $p->status, $p->reference, $p->recorder?->name ?? 'Online', $p->note,
                        ]);

                        return FeeExport::xlsx('fee-payments-' . now()->format('Y-m-d') . '.xlsx',
                            ['Date', 'Receipt', 'Student', 'Class', 'Fee', 'Amount', 'Method', 'Status', 'Reference', 'Recorded by', 'Note'], $rows);
                    }),
            ])
            ->actions([
                FeeActions::receipt(Tables\Actions\Action::class),
                FeeActions::reversePayment(Tables\Actions\Action::class),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFeePayments::route('/')];
    }
}
