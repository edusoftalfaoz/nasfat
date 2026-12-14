<?php

namespace App\Http\Controllers;

use App\Models\FeePayment;
use Barryvdh\DomPDF\Facade\Pdf;

class FeeReceiptController extends Controller
{
    public function show(FeePayment $payment)
    {
        $user = auth()->user();

        abort_unless(
            $user->hasPermission('fee_payments.view') || ($payment->user_id !== null && $payment->user_id === $user->id),
            403
        );
        abort_unless(in_array($payment->status, [FeePayment::SUCCESS, FeePayment::REVERSED], true), 404);

        $payment->load(['invoice.items', 'invoice.student', 'recorder']);

        return Pdf::loadView('fees.receipt', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'school' => getSchoolDetails(),
        ])->setPaper('a5', 'portrait')->stream($payment->receipt_no . '.pdf');
    }
}
