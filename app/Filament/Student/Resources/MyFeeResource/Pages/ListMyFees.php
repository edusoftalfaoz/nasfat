<?php

namespace App\Filament\Student\Resources\MyFeeResource\Pages;

use App\Filament\Student\Resources\MyFeeResource;
use App\Services\PaystackService;
use Filament\Resources\Pages\ListRecords;

class ListMyFees extends ListRecords
{
    protected static string $resource = MyFeeResource::class;

    public function getSubheading(): ?string
    {
        return app(PaystackService::class)->configured()
            ? 'Pay securely online with your card, bank transfer or USSD. You can pay in instalments where allowed.'
            : 'Online payment is not switched on yet. Please pay at the school bursary; your balance updates once the bursar records it.';
    }
}
