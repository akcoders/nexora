<?php

use App\Http\Controllers\Api\AppConfigController;
use App\Http\Controllers\Api\AppDownloadController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ComplaintVisitController;
use App\Http\Controllers\Api\HrSelfServiceController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\LibraryFileController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PremisesController;
use App\Http\Controllers\Api\PushDeviceController;
use App\Http\Controllers\Api\ServiceJobController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/app-config', AppConfigController::class);
    Route::get('/app/download', AppDownloadController::class)->middleware('throttle:30,1')->name('api.app.download');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    // Library documents open in the app's viewer from the temporary signed URL in the guide detail.
    Route::get('/library/files/{resource}', LibraryFileController::class)->middleware('signed')->whereNumber('resource')->name('api.library.files');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::patch('/auth/language', [AuthController::class, 'updateLanguage']);
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:10,1');
        Route::post('/push/devices', [PushDeviceController::class, 'store']);
        Route::post('/push/devices/remove', [PushDeviceController::class, 'destroy']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::get('/premises', [PremisesController::class, 'index']);
        Route::get('/attendance', [AttendanceController::class, 'index']);
        Route::get('/attendance/today', [AttendanceController::class, 'today']);
        Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn']);
        Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut']);
        Route::get('/hr-self-service', [HrSelfServiceController::class, 'index']);
        Route::post('/leave-requests', [HrSelfServiceController::class, 'storeLeave']);
        Route::post('/expense-vouchers', [HrSelfServiceController::class, 'storeVoucher']);
        Route::get('/tasks', [TaskController::class, 'index']);
        Route::get('/tasks/{task}', [TaskController::class, 'show']);
        Route::post('/tasks/{task}/subtasks', [App\Http\Controllers\TaskController::class, 'subtask']);
        Route::post('/tasks/{task}/due-date', [App\Http\Controllers\TaskController::class, 'dueDate']);
        Route::get('/tasks/{task}/actions/{action}/attachments/{attachment}', [App\Http\Controllers\TaskController::class, 'attachment'])->whereNumber('attachment');
        Route::post('/tasks/{task}/action', [TaskController::class, 'action']);
        Route::get('/complaint-visits', [ComplaintVisitController::class, 'index']);
        Route::get('/complaint-visits/{visit}', [ComplaintVisitController::class, 'show']);
        Route::post('/complaints/{complaint}/visits/{visit}/report', [ComplaintVisitController::class, 'report'])->scopeBindings();
        Route::get('/library/filters', [LibraryController::class, 'filters']);
        Route::get('/library', [LibraryController::class, 'index']);
        Route::get('/library/{article}', [LibraryController::class, 'show'])->whereNumber('article');
        Route::get('/service-jobs', [ServiceJobController::class, 'index']);
        Route::get('/service-jobs/{service_job}', [ServiceJobController::class, 'show']);
        Route::post('/service-jobs/{service_job}/contact', [ServiceJobController::class, 'contact']);
        Route::post('/service-jobs/{service_job}/journey', [ServiceJobController::class, 'startJourney']);
        Route::post('/service-jobs/{service_job}/arrival', [ServiceJobController::class, 'arrive']);
        Route::post('/service-jobs/{service_job}/inspection', [ServiceJobController::class, 'startInspection']);
        Route::post('/service-jobs/{service_job}/post-inspection', [ServiceJobController::class, 'startPostInspection']);
        Route::put('/service-jobs/{service_job}/inspection-items/{inspection_item}', [ServiceJobController::class, 'saveInspectionItem']);
        Route::post('/service-jobs/{service_job}/inspection/complete', [ServiceJobController::class, 'completeInspection']);
        Route::post('/service-jobs/{service_job}/post-inspection/complete', [ServiceJobController::class, 'completePostInspection']);
        Route::post('/service-jobs/{service_job}/estimates', [ServiceJobController::class, 'storeEstimate']);
        Route::post('/service-jobs/{service_job}/estimates/{estimate}/decision', [ServiceJobController::class, 'decideEstimate']);
        Route::post('/service-jobs/{service_job}/service/start', [ServiceJobController::class, 'startService']);
        Route::post('/service-jobs/{service_job}/services', [ServiceJobController::class, 'storePerformedService']);
        Route::post('/service-jobs/{service_job}/materials', [ServiceJobController::class, 'storeMaterial']);
        Route::post('/service-jobs/{service_job}/photos', [ServiceJobController::class, 'uploadPhoto']);
        Route::post('/service-jobs/{service_job}/signatures', [ServiceJobController::class, 'storeSignature']);
        Route::post('/service-jobs/{service_job}/service/complete', [ServiceJobController::class, 'completeServiceWork']);
        Route::post('/service-jobs/{service_job}/payments', [ServiceJobController::class, 'recordPayment']);
        Route::post('/service-jobs/{service_job}/complete', [ServiceJobController::class, 'complete']);
    });
});
