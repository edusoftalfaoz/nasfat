<?php

namespace App\Filament\Resources\StudentFeeResource\Pages;

use App\Filament\Actions\FeeActions;
use App\Filament\Resources\StudentFeeResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ViewStudentFee extends ViewRecord
{
    protected static string $resource = StudentFeeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            FeeActions::recordPayment(Action::class)->after(fn () => $this->refreshFormData(['amount_paid', 'status'])),
            FeeActions::discount(Action::class),
            FeeActions::cancelInvoice(Action::class),
        ];
    }
}
