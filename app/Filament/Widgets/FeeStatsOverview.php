<?php

namespace App\Filament\Widgets;

use App\Models\FeePayment;
use App\Models\StudentFee;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FeeStatsOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false; // shown on the invoices page only, not on the dashboard

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission('fee_invoices.view');
    }

    protected function getStats(): array
    {
        $live = StudentFee::where('status', '!=', StudentFee::CANCELLED);
        $billed = (float) (clone $live)->sum('total');
        $collected = (float) (clone $live)->sum('amount_paid');
        $overdue = StudentFee::outstanding()->whereDate('due_date', '<', today());
        $online = (float) FeePayment::where(['status' => 'success', 'method' => 'paystack'])->sum('amount');

        return [
            Stat::make('Total billed', Money::format($billed))->icon('heroicon-o-document-text'),
            Stat::make('Collected', Money::format($collected))
                ->description($billed > 0 ? round($collected / $billed * 100) . '% of billed · ' . Money::format($online) . ' online' : null)
                ->color('success')->icon('heroicon-o-banknotes'),
            Stat::make('Outstanding', Money::format(max($billed - $collected, 0)))->color('danger')->icon('heroicon-o-exclamation-circle'),
            Stat::make('Overdue invoices', (string) $overdue->count())->description(Money::format((float) $overdue->sum('total') - (float) $overdue->sum('amount_paid')) . ' overdue')->color('warning')->icon('heroicon-o-clock'),
        ];
    }
}
