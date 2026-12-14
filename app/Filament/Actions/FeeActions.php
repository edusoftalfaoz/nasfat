<?php

namespace App\Filament\Actions;

use App\Models\FeePayment;
use App\Models\StudentFee;
use App\Services\FeeException;
use App\Services\FeeService;
use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * Staff fee actions, written once and used by both the invoice table rows and the invoice page header.
 * $action is Filament\Tables\Actions\Action or Filament\Actions\Action (identical fluent API).
 */
class FeeActions
{
    private static function can(string $permission): bool
    {
        return (bool) auth()->user()?->hasPermission($permission);
    }

    /** Runs a service call, turning FeeException into a friendly red notification. */
    private static function attempt(callable $fn, string $successTitle, ?string $successBody = null): void
    {
        try {
            $fn();
            Notification::make()->success()->title($successTitle)->body($successBody)->send();
        } catch (FeeException $e) {
            Notification::make()->danger()->title('Not done')->body($e->getMessage())->send();
        }
    }

    public static function recordPayment(string $action)
    {
        return $action::make('record_payment')
            ->label('Record payment')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (StudentFee $record) => self::can('fee_payments.record') && $record->isPayable())
            ->modalHeading(fn (StudentFee $record) => "Record payment — {$record->student_name}")
            ->modalDescription(fn (StudentFee $record) => 'Outstanding balance: ' . Money::format($record->balance))
            ->form(fn (StudentFee $record) => [
                TextInput::make('amount')->label('Amount received (₦)')->numeric()->prefix('₦')->required()->minValue(0.01)->maxValue((float) $record->balance)->default($record->balance),
                Select::make('method')->label('How was it paid?')->required()->default('cash')
                    ->options(collect(FeePayment::METHODS)->except('paystack')->all()),
                DatePicker::make('paid_on')->label('Date received')->default(now())->maxDate(now())->required(),
                TextInput::make('reference')->label('Teller / transfer reference (optional)')->maxLength(100),
                Textarea::make('note')->rows(2)->maxLength(500),
            ])
            ->action(function (StudentFee $record, array $data) {
                self::attempt(function () use ($record, $data) {
                    $p = app(FeeService::class)->recordOfflinePayment($record, $data['amount'], $data['method'], auth()->user(), $data['paid_on'], $data['note'] ?? null, $data['reference'] ?? null);
                    session()->flash('last_receipt', $p->receipt_no);
                }, 'Payment recorded', 'Receipt ' . (session('last_receipt') ?? ''));
            });
    }

    public static function discount(string $action)
    {
        return $action::make('discount')
            ->label('Discount / waiver')
            ->icon('heroicon-o-receipt-percent')
            ->color('warning')
            ->visible(fn (StudentFee $record) => self::can('fee_invoices.discount') && $record->status !== StudentFee::CANCELLED)
            ->modalDescription(fn (StudentFee $record) => 'Subtotal ' . Money::format($record->subtotal) . ' · already paid ' . Money::format($record->amount_paid))
            ->form(fn (StudentFee $record) => [
                TextInput::make('discount')->label('Total discount on this invoice (₦)')->numeric()->prefix('₦')->required()->minValue(0)->maxValue((float) $record->subtotal)->default($record->discount)
                    ->helperText('This replaces any earlier discount. Enter the full subtotal to waive the whole fee.'),
                Textarea::make('note')->label('Reason')->required()->rows(2)->maxLength(500),
            ])
            ->action(fn (StudentFee $record, array $data) => self::attempt(
                fn () => app(FeeService::class)->applyDiscount($record, $data['discount'], 'Discount ' . Money::format($data['discount']) . ': ' . $data['note'] . ' (by ' . auth()->user()->name . ')'),
                'Discount applied'
            ));
    }

    public static function cancelInvoice(string $action)
    {
        return $action::make('cancel_invoice')
            ->label('Cancel invoice')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('The invoice will be voided. This is only possible when no payment has been made on it.')
            ->visible(fn (StudentFee $record) => self::can('fee_invoices.cancel') && $record->status !== StudentFee::CANCELLED)
            ->action(fn (StudentFee $record) => self::attempt(fn () => app(FeeService::class)->cancel($record), 'Invoice cancelled'));
    }

    public static function reversePayment(string $action)
    {
        return $action::make('reverse')
            ->label('Reverse')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->visible(fn (FeePayment $record) => self::can('fee_payments.reverse') && $record->status === FeePayment::SUCCESS)
            ->modalHeading('Reverse this payment?')
            ->modalDescription(fn (FeePayment $record) => $record->isOnline()
                ? 'This removes it from the student\'s balance. The money is NOT sent back automatically; refund it from your Paystack dashboard if needed.'
                : 'This removes it from the student\'s balance and keeps a record that it was reversed.')
            ->form([Textarea::make('reason')->required()->rows(2)->maxLength(250)])
            ->action(fn (FeePayment $record, array $data) => self::attempt(
                fn () => app(FeeService::class)->reversePayment($record, auth()->user(), $data['reason']),
                'Payment reversed'
            ));
    }

    public static function receipt(string $action)
    {
        return $action::make('receipt')
            ->label('Receipt')
            ->icon('heroicon-o-document-arrow-down')
            ->visible(fn (FeePayment $record) => in_array($record->status, [FeePayment::SUCCESS, FeePayment::REVERSED], true))
            ->url(fn (FeePayment $record) => route('fees.receipt', $record))
            ->openUrlInNewTab();
    }
}
