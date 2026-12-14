<?php

namespace App\Filament\Student\Resources;

use App\Filament\Student\Resources\MyFeeResource\Pages;
use App\Filament\Student\Resources\MyFeeResource\RelationManagers\PaymentsRelationManager;
use App\Models\StudentFee;
use App\Services\FeeException;
use App\Services\FeeService;
use App\Services\PaystackService;
use App\Support\Money;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** The student's own fees. Every query is scoped to the signed-in student, so records of others are unreachable. */
class MyFeeResource extends Resource
{
    protected static ?string $model = StudentFee::class;

    protected static ?string $slug = 'my-fees';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'School Fees';

    protected static ?string $modelLabel = 'fee invoice';

    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('user_id', auth()->id())
            ->where('status', '!=', StudentFee::CANCELLED);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->outstanding()->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No fee invoices yet')
            ->columns([
                Tables\Columns\TextColumn::make('title')->description(fn (StudentFee $r) => trim("{$r->session} {$r->term}"))->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('total')->money('NGN'),
                Tables\Columns\TextColumn::make('amount_paid')->label('Paid')->money('NGN')->color('success'),
                Tables\Columns\TextColumn::make('balance')->money('NGN')->weight('bold')->color(fn (StudentFee $r) => (float) $r->balance > 0 ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('status')->badge()->formatStateUsing(fn (string $state, StudentFee $r) => $r->isOverdue() ? 'Overdue' : ucfirst($state))
                    ->color(fn (StudentFee $r) => match (true) {
                        $r->status === 'paid' => 'success',
                        $r->isOverdue() => 'danger',
                        $r->status === 'partial' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('due_date')->date()->placeholder('—'),
            ])
            ->actions([
                static::payAction(),
                Tables\Actions\ViewAction::make()->label('Details'),
            ]);
    }

    /** Shared by the table row and the view page. */
    public static function payAction(string $action = Action::class): Action|\Filament\Actions\Action
    {
        return $action::make('pay')
            ->label('Pay online')
            ->icon('heroicon-o-credit-card')
            ->color('success')
            ->visible(fn (StudentFee $record) => $record->isPayable())
            ->modalHeading(fn (StudentFee $record) => 'Pay: ' . $record->title)
            ->modalSubmitActionLabel('Continue to Paystack')
            ->form(fn (StudentFee $record) => [
                Placeholder::make('summary')->hiddenLabel()->content(new HtmlString(
                    'Outstanding balance: <strong>' . Money::format($record->balance) . '</strong>'
                    . (! $record->allow_installments
                        ? '<br><span class="text-sm">This fee must be paid in full.</span>'
                        : ((float) $record->min_installment > 0 ? '<br><span class="text-sm">You can pay in instalments. Minimum part-payment: ' . Money::format($record->min_installment) . '.</span>' : '<br><span class="text-sm">You can pay in instalments.</span>'))
                )),
                TextInput::make('amount')
                    ->label('Amount to pay now (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->default($record->balance)
                    ->readOnly(! $record->allow_installments)
                    ->required()
                    ->rules([fn () => function (string $attribute, $value, \Closure $fail) use ($record) {
                        try {
                            app(FeeService::class)->assertPayableAmount($record, $value);
                        } catch (FeeException $e) {
                            $fail($e->getMessage());
                        }
                    }]),
            ])
            ->action(function (StudentFee $record, array $data) {
                try {
                    $started = app(FeeService::class)->startOnlinePayment($record, auth()->user(), $data['amount']);
                } catch (FeeException $e) {
                    Notification::make()->danger()->title('Payment not started')->body($e->getMessage())->send();

                    return null;
                }

                return redirect()->away($started['url']);
            })
            ->hidden(fn (StudentFee $record) => ! $record->isPayable() || ! app(PaystackService::class)->configured());
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMyFees::route('/'),
            'view' => Pages\ViewMyFee::route('/{record}'),
        ];
    }
}
