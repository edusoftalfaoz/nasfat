<?php

namespace App\Filament\Resources\StudentFeeResource\Pages;

use App\Filament\Resources\StudentFeeResource;
use App\Models\User;
use App\Services\FeeException;
use App\Services\FeeService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class CreateStudentFee extends CreateRecord
{
    protected static string $resource = StudentFeeResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(FeeService::class)->createInvoice(User::findOrFail($data['user_id']), $data, $data['items'] ?? [], auth()->id());
        } catch (FeeException $e) {
            Notification::make()->danger()->title('Invoice not created')->body($e->getMessage())->send();
            throw new Halt();
        }
    }
}
