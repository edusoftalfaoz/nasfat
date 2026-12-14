<?php

namespace App\Filament\Student\Resources\MyFeeResource\RelationManagers;

use App\Models\FeePayment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payment history';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [FeePayment::SUCCESS, FeePayment::PENDING, FeePayment::REVERSED]))
            ->columns([
                Tables\Columns\TextColumn::make('paid_at')->label('Date')->dateTime('d M Y, H:i')->placeholder('Awaiting confirmation')->sortable(),
                Tables\Columns\TextColumn::make('receipt_no')->label('Receipt')->placeholder('—'),
                Tables\Columns\TextColumn::make('amount')->money('NGN'),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => FeePayment::METHODS[$state] ?? $state),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'success' => 'success', 'pending' => 'warning', default => 'danger',
                }),
            ])
            ->actions([
                Tables\Actions\Action::make('receipt')
                    ->label('Receipt')
                    ->icon('heroicon-o-document-arrow-down')
                    ->visible(fn (FeePayment $r) => $r->status === FeePayment::SUCCESS)
                    ->url(fn (FeePayment $r) => route('fees.receipt', $r))
                    ->openUrlInNewTab(),
            ])
            ->defaultSort('id', 'desc')
            ->paginated(false);
    }
}
