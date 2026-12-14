<?php

namespace App\Http\Controllers;

use App\Filament\Student\Resources\MyFeeResource;
use App\Models\FeePayment;
use App\Services\FeeService;
use App\Services\PaystackException;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;

/** Where Paystack sends the student's browser after checkout. We ask Paystack what happened; we never trust the URL. */
class PaystackCallbackController extends Controller
{
    public function __invoke(Request $request, FeeService $fees)
    {
        $reference = (string) ($request->query('reference') ?: $request->query('trxref'));
        $payment = $reference !== '' ? FeePayment::where('reference', $reference)->first() : null;

        if (! $payment) {
            return redirect(MyFeeResource::getUrl('index', panel: 'student'));
        }

        try {
            $payment = $fees->verifyAndConfirm($reference) ?? $payment;
        } catch (PaystackException) {
            Notification::make()->warning()->persistent()
                ->title('We could not confirm your payment yet')
                ->body('If your account was debited, it will show here automatically within a few minutes.')->send();

            return redirect(MyFeeResource::getUrl('view', ['record' => $payment->student_fee_id], panel: 'student'));
        }

        match ($payment->status) {
            FeePayment::SUCCESS => Notification::make()->success()->title('Payment successful')->body("Receipt {$payment->receipt_no}")->send(),
            FeePayment::FAILED => Notification::make()->danger()->title('Payment was not completed')->body('You have not been charged. You can try again.')->send(),
            default => Notification::make()->info()->title('Payment is processing')->body('We will update this page as soon as the bank confirms.')->send(),
        };

        return redirect(MyFeeResource::getUrl('view', ['record' => $payment->student_fee_id], panel: 'student'));
    }
}
