<?php

use App\Http\Controllers\BroadsheetController;
use App\Http\Controllers\FeeReceiptController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HomeworkController;
use App\Http\Controllers\HOSRemarkController;
use App\Http\Controllers\PaystackCallbackController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\ReportCardPdfController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\TeacherRemarkController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

/*
|--------------------------------------------------------------------------
| Staff-only routes (must be signed in AND hold the permission)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    // Broadsheets
    Route::middleware('permission:report_cards.view')->group(function () {
        Route::get('/admin/broadsheets/{record}/view', [BroadsheetController::class, 'view'])
            ->name('filament.admin.resources.broadsheets.view');
        Route::post('/admin/broadsheets/{record}/regenerate', [BroadsheetController::class, 'regenerate'])
            ->name('broadcast.regenerate');
        Route::get('/admin/broadsheets/{record}/download', [BroadsheetController::class, 'downloadPdf'])
            ->name('broadcast.download');

        Route::get('/report-cards/{record}', [ReportCardController::class, 'show'])
            ->name('report-cards.show');
    });

    Route::get('/download-report-cards/{recordId}', [ReportCardPdfController::class, 'downloadReportCards'])
        ->middleware('permission:report_cards.download')
        ->name('download-report-cards');

    // Teacher / head-of-school remarks
    Route::middleware('permission:report_cards.manage_remarks')->group(function () {
        Route::post('/teacher-remark/save', [TeacherRemarkController::class, 'store'])->name('teacher-remark.save');
        Route::get('/teacher-remark/{studentId}/{resultRootId}', [TeacherRemarkController::class, 'getRemark'])->name('teacher-remark.get');
        Route::post('/hos-remark/save', [HOSRemarkController::class, 'store'])->name('hos-remark.save');
        Route::get('/hos-remark/{studentId}/{resultRootId}', [HOSRemarkController::class, 'getRemark'])->name('hos-remark.get');
    });

    // A student downloading their own result
    Route::get('/download-result/{recordId}', [ResultController::class, 'downloadResult'])->name('download.result');

    // Homework attachments (controller checks the viewer is staff or in the right class)
    Route::get('/homework/{homework}/download', [HomeworkController::class, 'download'])->name('homework.download');

    // Fee receipts: owner (student) or staff with fee_payments.view
    Route::get('/fees/receipts/{payment}', [FeeReceiptController::class, 'show'])->name('fees.receipt');
});

/*
|--------------------------------------------------------------------------
| Paystack
|--------------------------------------------------------------------------
| The callback is where Paystack sends the *browser* back; it only verifies the reference with
| Paystack's API, so it needs no session. The webhook is server-to-server and is authenticated by
| its HMAC signature (CSRF-exempt in bootstrap/app.php).
*/
Route::get('/fees/paystack/callback', PaystackCallbackController::class)->name('fees.paystack.callback');
Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');
