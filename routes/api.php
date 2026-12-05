<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CompanyController;
// use App\Http\Controllers\StructuresnewController;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\OvertimeAttendanceController;
use App\Http\Controllers\Api\AttendanceTrackingController;
use App\Http\Controllers\Api\HolidayController;
use App\Http\Controllers\Api\EmployeeDirectoryController;
use App\Http\Controllers\Api\ToilBalanceController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AppSettingController;
use App\Http\Controllers\Api\SopController as MobileSopController;
use App\Http\Controllers\Api\OvertimeAssignmentController;
use App\Http\Controllers\Api\LeaveRequestController as MobileLeaveController;
use App\Http\Controllers\Api\TrainingController as MobileTrainingController;
use App\Http\Controllers\Api\TrainingMonitorController as MobileTrainingMonitorController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

/*
|--------------------------------------------------------------------------
| Integrasi antar aplikasi (server ke server)
|--------------------------------------------------------------------------
| Dipanggil aplikasi formrequest, wajib header X-Api-Key (lihat VerifyApiKey).
| Path tidak diubah supaya formrequest cukup menambah header.
| Dihapus: /user (melewati device check mobile), /finance, /employee, /signature
| (method tidak ada di ApiController dan tidak dipanggil aplikasi mana pun).
*/
Route::middleware(['api.key', 'throttle:60,1'])->group(function () {
    Route::get('/company/{id}', [CompanyController::class, 'show']);
    Route::get('/manager/{employeeId}', [ApiController::class, 'getManagerByEmployee']);
});

// Public routes
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/mobile/login', [AuthController::class, 'login']);
});

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/mobile/config', [AuthController::class, 'appConfig']);
    Route::get('/mobile/photo/{path}', [AuthController::class, 'photo'])
        ->where('path', '.*')
        ->name('mobile.photo');
});

// Protected routes
Route::middleware(['auth:sanctum', 'device.check', 'mobile.access'])->group(function () {
    Route::post('/mobile/logout', [AuthController::class, 'logout']);
    Route::get('/mobile/me', [AuthController::class, 'me']);
    Route::get('/mobile/profile', [AuthController::class, 'profile']);
    // Ganti password: aturan sama dengan web, sesi web & token lain dicabut, HP ini tetap login
    Route::post('/mobile/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1');
    // Attendance — throttle ketat karena hit DeepFace service
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/mobile/attendance/checkin', [AttendanceController::class, 'checkin']);
        Route::post('/mobile/attendance/checkout', [AttendanceController::class, 'checkout']);
        Route::post('/mobile/overtime/checkin', [OvertimeAttendanceController::class, 'checkin']);
        Route::post('/mobile/overtime/checkout', [OvertimeAttendanceController::class, 'checkout']);
    });
    // Read-only endpoints
    // Posisi dari pelacakan latar belakang: dikirim per batch kira-kira tiap menit
    Route::post('/mobile/attendance/tracking/location', [AttendanceTrackingController::class, 'location'])->middleware('throttle:120,1');
    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/mobile/attendance/history', [AttendanceController::class, 'history']);
        Route::get('/mobile/attendance/today', [AttendanceController::class, 'today']);
        Route::get('/mobile/overtime/today', [OvertimeAttendanceController::class, 'today']);
        Route::get('/mobile/overtime/history', [OvertimeAttendanceController::class, 'history']);
        Route::get('/mobile/holidays', [HolidayController::class, 'index']);
        Route::get('/mobile/toil/balance', [ToilBalanceController::class, 'index']);
        // Pengumuman dari HR (hanya baca; isi dikirim sebagai blok teks, bukan HTML)
        Route::get('/mobile/announcements', [AnnouncementController::class, 'index']);
        Route::get('/mobile/announcements/{id}', [AnnouncementController::class, 'show'])->whereUuid('id');
        // Hanya baca; permission ManageEmployee | ManageEmployeeSPVManager | ViewEmployee dicek di controller
        Route::get('/mobile/employees', [EmployeeDirectoryController::class, 'index']);
        Route::get('/mobile/employees/{id}', [EmployeeDirectoryController::class, 'show'])->whereUuid('id');
        Route::get('/mobile/roster', [AttendanceController::class, 'myRoster']);
        // Assignment lembur (permission assignment dicek di controller; aturan sama dengan web TOIL → Assignment)
        Route::get('/mobile/assignments', [OvertimeAssignmentController::class, 'index']);
        Route::get('/mobile/assignments/options', [OvertimeAssignmentController::class, 'options']);
        Route::get('/mobile/assignments/{id}', [OvertimeAssignmentController::class, 'show'])->whereUuid('id');
        // Cuti: pengajuan (leave.request) & approval (leave.approve); permission dicek di controller
        Route::get('/mobile/leave/options', [MobileLeaveController::class, 'options']);
        Route::get('/mobile/leave/estimate', [MobileLeaveController::class, 'estimate']);
        Route::get('/mobile/leave/requests', [MobileLeaveController::class, 'index']);
        Route::get('/mobile/leave/approvals', [MobileLeaveController::class, 'approvals']);
        Route::get('/mobile/leave/approvals/{id}', [MobileLeaveController::class, 'approval'])->whereUuid('id');
        // Pengaturan dari HR (kunci aplikasi sidik jari / PIN), lihat halaman web Mobile App Setting
        Route::get('/mobile/app-settings', [AppSettingController::class, 'show']);
        // Pelacakan lokasi selama jam kerja (store_bound)
        Route::get('/mobile/attendance/tracking', [AttendanceTrackingController::class, 'show']);
        Route::post('/mobile/attendance/tracking/events/{id}/reason', [AttendanceTrackingController::class, 'reason'])->whereUuid('id');
                Route::post('/mobile/push-token', [AuthController::class, 'registerPushToken']); // tambahkan di sini

        // SOP yang didistribusikan ke karyawan ini (hanya versi berlaku). Layar SOP di aplikasi wajib
        // memblokir screenshot & rekam layar (expo-screen-capture).
        Route::get('/mobile/sop', [MobileSopController::class, 'index'])->name('mobile.sop.index');
        // Training: hanya yang ditujukan kepada karyawan ini (dicek di controller)
        Route::get('/mobile/training', [MobileTrainingController::class, 'index'])->name('mobile.training.index');
        // Pemantauan training (hanya baca, ManageTraining | ViewTraining dicek di controller): semua training + penerimanya
        Route::get('/mobile/training-monitor', [MobileTrainingMonitorController::class, 'index'])->name('mobile.training-monitor.index');
        Route::get('/mobile/training-monitor/{id}', [MobileTrainingMonitorController::class, 'show'])->whereUuid('id')->name('mobile.training-monitor.show');
        Route::get('/mobile/training/{id}', [MobileTrainingController::class, 'show'])->whereUuid('id')->name('mobile.training.show');
        Route::get('/mobile/training/{id}/quiz', [MobileTrainingController::class, 'quiz'])->whereUuid('id')->name('mobile.training.quiz');
        Route::get('/mobile/training/{id}/file', [MobileTrainingController::class, 'file'])->whereUuid('id')->name('mobile.training.file');
        Route::get('/mobile/training/{id}/attachments/{attachmentId}', [MobileTrainingController::class, 'attachment'])
            ->whereUuid('id')->whereUuid('attachmentId')->name('mobile.training.attachment');
        Route::get('/mobile/sop/{id}', [MobileSopController::class, 'show'])->whereUuid('id')->name('mobile.sop.show');
        Route::get('/mobile/sop/{id}/file', [MobileSopController::class, 'file'])->whereUuid('id')->name('mobile.sop.file');
        Route::get('/mobile/sop/{id}/attachments/{attachmentId}', [MobileSopController::class, 'attachment'])
            ->whereUuid('id')->whereUuid('attachmentId')->name('mobile.sop.attachment');
    });
    Route::middleware('throttle:20,1')->group(function () {
        Route::post('/mobile/assignments', [OvertimeAssignmentController::class, 'store']);
        Route::post('/mobile/leave/requests', [MobileLeaveController::class, 'store']);
        Route::post('/mobile/leave/approvals/{id}/approve', [MobileLeaveController::class, 'approve'])->whereUuid('id');
        Route::post('/mobile/leave/approvals/{id}/reject', [MobileLeaveController::class, 'reject'])->whereUuid('id');
        Route::put('/mobile/assignments/{id}', [OvertimeAssignmentController::class, 'update'])->whereUuid('id');
        Route::post('/mobile/assignments/{id}/cancel', [OvertimeAssignmentController::class, 'cancel'])->whereUuid('id');
        Route::post('/mobile/sop/{id}/acknowledge', [MobileSopController::class, 'acknowledge'])->whereUuid('id')->name('mobile.sop.acknowledge');
        Route::post('/mobile/training/{id}/submit', [MobileTrainingController::class, 'submit'])->whereUuid('id')->name('mobile.training.submit');
        Route::post('/mobile/training/{id}/complete', [MobileTrainingController::class, 'complete'])->whereUuid('id')->name('mobile.training.complete');
        Route::post('/mobile/training/{id}/attachments/{attachmentId}/link', [MobileTrainingController::class, 'openLink'])
            ->whereUuid('id')->whereUuid('attachmentId')->name('mobile.training.open-link');
        Route::post('/mobile/sop/{id}/event', [MobileSopController::class, 'event'])->whereUuid('id')->name('mobile.sop.event');
        Route::post('/mobile/sop/{id}/change-request', [MobileSopController::class, 'proposeChange'])->whereUuid('id')->name('mobile.sop.change-request');
        // Unduh (permission DownloadSop): tautan bertanda tangan untuk dibuka di browser HP
        Route::post('/mobile/sop/{id}/download', [MobileSopController::class, 'downloadLink'])->whereUuid('id')->name('mobile.sop.download');
    });
});
// Unduh SOP dari browser HP: tanpa token, hanya dengan tautan bertanda tangan berumur pendek dari
// POST /mobile/sop/{id}/download. Tanda tangan, akses aplikasi, penerima, dan DownloadSop dicek di controller.
Route::get('/mobile/sop-download/{id}/{user}', [MobileSopController::class, 'downloadFile'])
    ->whereUuid('id')->whereUuid('user')->middleware('throttle:10,1')->name('mobile.sop.download-file');
// Lampiran training (video / Office) dibuka di browser HP lewat tautan bertanda tangan dari POST .../link
Route::get('/mobile/training-file/{id}/{user}', [MobileTrainingController::class, 'openFile'])
    ->whereUuid('id')->whereUuid('user')->middleware('throttle:30,1')->name('mobile.training.open-file');
