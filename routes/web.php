<?php

use App\Http\Controllers\BoardMemberController;
use App\Http\Controllers\BroadsheetController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CumulativeReportController;
use App\Http\Controllers\FeeReceiptController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HomeworkController;
use App\Http\Controllers\HOSRemarkController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\OverallRankingController;
use App\Http\Controllers\PaystackCallbackController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\ReportCardPdfController;
use App\Http\Controllers\ResultController;
use App\Http\Controllers\StudentCumulativeReportController;
use App\Http\Controllers\SubjectRankingController;
use App\Http\Controllers\TeacherRemarkController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public website
|--------------------------------------------------------------------------
*/
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/news', [NewsController::class, 'index'])->name('news.index');
Route::get('/news/{slug}', [NewsController::class, 'show'])->name('news.show');

Route::get('/board-members', [BoardMemberController::class, 'index'])->name('board-members.index');
Route::get('/board-members/{boardMember:slug}', [BoardMemberController::class, 'show'])->name('board-members.show');

Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('contact.store');

/*
|--------------------------------------------------------------------------
| Signed-in users
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {

    // ----- Student: own cumulative report (the controller limits it to the student themself) -----
    Route::get('/my-cumulative-report/select', [StudentCumulativeReportController::class, 'select'])->name('student.cumulative-reports.select');
    Route::get('/my-cumulative-report/go', [StudentCumulativeReportController::class, 'go'])->name('student.cumulative-reports.go');
    Route::get('/my-cumulative-report/show', [StudentCumulativeReportController::class, 'show'])->name('student.cumulative-reports.show');

    // ----- Student: download own result -----
    Route::get('/download-result/{recordId}', [ResultController::class, 'downloadResult'])->name('download.result');

    // ----- Homework attachment (controller checks: staff with homework.view, or a student of that class) -----
    Route::get('/homework/{homework}/download', [HomeworkController::class, 'download'])->name('homework.download');

    // ----- Fee receipt (owner student, or staff with fee_payments.view) -----
    Route::get('/fees/receipts/{payment}', [FeeReceiptController::class, 'show'])->name('fees.receipt');

    /*
     | ----- Staff: results, report cards, broadsheets, rankings -----
     | Needs the "View report cards & broadsheets" permission (report_cards.view).
     */
    Route::middleware('permission:report_cards.view')->group(function () {
        Route::get('/report-cards/{record}', [ReportCardController::class, 'show'])->name('report-cards.show');

        // Cumulative report for a whole class
        Route::get('/cumulative-reports/select', [CumulativeReportController::class, 'select'])->name('cumulative-reports.select');
        Route::get('/cumulative-reports/go', [CumulativeReportController::class, 'go'])->name('cumulative-reports.go');
        Route::get('/cumulative-reports/show', [CumulativeReportController::class, 'show'])->name('cumulative-reports.show');

        // Broadsheets
        Route::get('/admin/broadsheets/{record}/view', [BroadsheetController::class, 'view'])->name('filament.admin.resources.broadsheets.view');
        Route::post('/admin/broadsheets/{record}/regenerate', [BroadsheetController::class, 'regenerate'])->name('broadcast.regenerate');
        Route::get('/admin/broadsheets/{record}/download', [BroadsheetController::class, 'downloadPdf'])->name('broadcast.download');
        Route::get('/admin/broadsheets/{record}/download-csv', [BroadsheetController::class, 'downloadCsv'])->name('broadcast.download.csv');

        // Overall / subject rankings (these were open to the whole internet before)
        Route::get('/overall-ranking/select', [OverallRankingController::class, 'select'])->name('overall-ranking.select');
        Route::get('/overall-ranking/classes', [OverallRankingController::class, 'getClasses'])->name('overall-ranking.classes');
        Route::get('/overall-ranking/show', [OverallRankingController::class, 'show'])->name('overall-ranking.show');
        Route::get('/overall-ranking/download-pdf', [OverallRankingController::class, 'downloadPdf'])->name('overall-ranking.download.pdf');
        Route::get('/overall-ranking/download-csv', [OverallRankingController::class, 'downloadCsv'])->name('overall-ranking.download.csv');

        Route::get('/subject-ranking/select', [SubjectRankingController::class, 'select'])->name('subject-ranking.select');
        Route::get('/subject-ranking/classes', [SubjectRankingController::class, 'getClasses'])->name('subject-ranking.classes');
        Route::get('/subject-ranking/subjects', [SubjectRankingController::class, 'getSubjects'])->name('subject-ranking.subjects');
        Route::get('/subject-ranking/show', [SubjectRankingController::class, 'show'])->name('subject-ranking.show');
        Route::get('/subject-ranking/download-pdf', [SubjectRankingController::class, 'downloadPdf'])->name('subject-ranking.download.pdf');
        Route::get('/subject-ranking/download-csv', [SubjectRankingController::class, 'downloadCsv'])->name('subject-ranking.download.csv');
    });

    Route::get('/download-report-cards/{recordId}', [ReportCardPdfController::class, 'downloadReportCards'])
        ->middleware('permission:report_cards.download')
        ->name('download-report-cards');

    // ----- Staff: teacher / head-of-school remarks -----
    Route::middleware('permission:report_cards.manage_remarks')->group(function () {
        Route::post('/teacher-remark/save', [TeacherRemarkController::class, 'store'])->name('teacher-remark.save');
        Route::get('/teacher-remark/{studentId}/{resultRootId}', [TeacherRemarkController::class, 'getRemark'])->name('teacher-remark.get');
        Route::post('/hos-remark/save', [HOSRemarkController::class, 'store'])->name('hos-remark.save');
        Route::get('/hos-remark/{studentId}/{resultRootId}', [HOSRemarkController::class, 'getRemark'])->name('hos-remark.get');
    });
});

/*
|--------------------------------------------------------------------------
| Paystack
|--------------------------------------------------------------------------
| Callback: where Paystack sends the browser back; it only verifies the reference with Paystack's API.
| Webhook: server-to-server, authenticated by HMAC signature (CSRF-exempt in bootstrap/app.php).
*/
Route::get('/fees/paystack/callback', PaystackCallbackController::class)->name('fees.paystack.callback');
Route::post('/webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');
