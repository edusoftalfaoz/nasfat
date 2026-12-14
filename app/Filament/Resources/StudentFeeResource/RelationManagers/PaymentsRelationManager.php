<?php

namespace App\Filament\Resources\StudentFeeResource\RelationManagers;

use App\Filament\Actions\FeeActions;
use App\Models\FeePayment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    public static function canViewForRecord(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageName): bool
    {
        return (bool) auth()->user()?->hasPermission('fee_payments.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('paid_at')->label('Date')->dateTime('d M Y, H:i')->placeholder('—'),
                Tables\Columns\TextColumn::make('receipt_no')->label('Receipt')->placeholder('—')->searchable(),
                Tables\Columns\TextColumn::make('amount')->money('NGN'),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => FeePayment::METHODS[$state] ?? $state),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'success' => 'success', 'pending' => 'warning', 'reversed' => 'gray', default => 'danger',
                }),
                Tables\Columns\TextColumn::make('recorder.name')->label('Recorded by')->placeholder('Online'),
                Tables\Columns\TextColumn::make('note')->limit(40)->placeholder('—')->tooltip(fn ($record) => $record->note),
            ])
            ->actions([
                FeeActions::receipt(Tables\Actions\Action::class),
                FeeActions::reversePayment(Tables\Actions\Action::class),
            ])
            ->defaultSort('id', 'desc')
            ->paginated(false);
    }
}
