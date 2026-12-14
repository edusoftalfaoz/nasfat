<?php

namespace App\Filament\Student\Resources\MyFeeResource\Pages;

use App\Filament\Student\Resources\MyFeeResource;
use App\Models\StudentFee;
use App\Services\FeeService;
use App\Support\Money;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewMyFee extends ViewRecord
{
    protected static string $resource = MyFeeResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Came back from Paystack but the webhook/callback hasn't landed yet? Settle any pending payment now.
        foreach ($this->record->payments()->where('status', 'pending')->where('created_at', '>', now()->subHours(6))->get() as $pending) {
            try {
                app(FeeService::class)->verifyAndConfirm($pending->reference);
            } catch (\Throwable) {
                // Paystack unreachable: leave it pending, the webhook will settle it.
            }
        }
        $this->record->refresh();
    }

    protected function getHeaderActions(): array
    {
        return [MyFeeResource::payAction(\Filament\Actions\Action::class)];
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make(fn (StudentFee $r) => $r->title)
                ->description(fn (StudentFee $r) => "Invoice {$r->invoice_no}")
                ->schema([
                    TextEntry::make('total')->money('NGN'),
                    TextEntry::make('amount_paid')->label('Paid so far')->money('NGN')->color('success'),
                    TextEntry::make('balance')->money('NGN')->weight('bold')->color(fn (StudentFee $r) => (float) $r->balance > 0 ? 'danger' : 'success'),
                    TextEntry::make('due_date')->date()->placeholder('—'),
                ])->columns(4),
            Section::make('What this covers')->schema([
                RepeatableEntry::make('items')->hiddenLabel()->schema([
                    TextEntry::make('name')->hiddenLabel(),
                    TextEntry::make('amount')->money('NGN')->hiddenLabel()->alignEnd(),
                ])->columns(2),
                TextEntry::make('discount')->visible(fn (StudentFee $r) => (float) $r->discount > 0)->formatStateUsing(fn ($state) => '−' . Money::format($state)),
            ])->collapsible(),
        ]);
    }
}
