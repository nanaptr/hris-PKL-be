<?php

use App\Http\Controllers\LemburanController;
use App\Http\Controllers\CutiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\Admin\AdminCutiController;
use App\Http\Controllers\Admin\AdminCollectiveLeaveController;
use App\Http\Controllers\DashboardController;

Route::middleware(['auth:sanctum'])->get('/user', function (Request $request) {
    return $request->user()->load(['employee', 'employee.position', 'employee.division']);
});

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'show']);
    Route::put('/profile', [\App\Http\Controllers\ProfileController::class, 'update']);
    // Kata sandi login: ganti milik sendiri; Admin mengatur ulang milik pengguna lain
    Route::put('/profile/password', [\App\Http\Controllers\AccountController::class, 'changeOwnPassword']);
    Route::put('/users/{email}/password', [\App\Http\Controllers\AccountController::class, 'resetPassword'])->middleware('role:admin');

    Route::prefix('cuti')->name('cuti.')->group(function () {
        Route::get('/', [CutiController::class, 'index'])->name('index');
        Route::get('/division/{divisionId}/{userId}', [CutiController::class, 'getAllByDivision'])->name('division');
        Route::get('/my-cuti', [CutiController::class, 'getAllById'])->name('my-cuti');
        Route::get('/template-email', [CutiController::class, 'emailTemplate'])->name('template-email'); // CUT-04
        Route::get('/{id}/attachment', [CutiController::class, 'attachment'])->name('attachment');       // CUT-13
        Route::get('/{id}', [CutiController::class, 'show'])->name('show');
        Route::post('/', [CutiController::class, 'store'])->name('store');
        Route::put('/{id}', [CutiController::class, 'update'])->name('update');
        Route::delete('/{id}', [CutiController::class, 'destroy'])->name('destroy');
        Route::get('/employee/{employeeId}', [CutiController::class, 'getByEmployeeId'])->name('employee');
    });

    Route::get('/collective-leaves', [AdminCollectiveLeaveController::class, 'index']);

    Route::prefix('admin/collective-leaves')->middleware('role:hr')->group(function () {
        Route::post('/', [AdminCollectiveLeaveController::class, 'store']);
        Route::delete('/{collectiveLeave}', [AdminCollectiveLeaveController::class, 'destroy']);
    });

    Route::get('/holidays', [\App\Http\Controllers\HolidayController::class, 'index']);
    Route::post('/holidays', [\App\Http\Controllers\HolidayController::class, 'store'])->middleware('role:admin,hr');
    Route::post('/holidays/sync-google', [\App\Http\Controllers\HolidayController::class, 'syncGoogle'])->middleware('role:admin,hr');
    Route::delete('/holidays/{date}', [\App\Http\Controllers\HolidayController::class, 'destroy'])->middleware('role:admin,hr');
    Route::get('/sync/state', [\App\Http\Controllers\SyncController::class, 'state']);
    Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'show']);
    Route::put('/settings', [\App\Http\Controllers\SettingsController::class, 'update'])->middleware('role:admin');
    Route::put('/settings/work-hours', [\App\Http\Controllers\SettingsController::class, 'workHours'])->middleware('role:hr,admin');
    // Hak akses menu per peran: semua boleh membaca, hanya Admin yang mengubah
    Route::get('/rbac', [\App\Http\Controllers\RbacController::class, 'show']);
    Route::put('/rbac', [\App\Http\Controllers\RbacController::class, 'update'])->middleware('role:admin');
    Route::delete('/rbac', [\App\Http\Controllers\RbacController::class, 'reset'])->middleware('role:admin');

    // Lampiran cuti (surat dokter): file di disk privat, akses dibatasi (LeaveAttachmentController)
    Route::post('/records/leaves/{id}/attachment', [\App\Http\Controllers\LeaveAttachmentController::class, 'store']);
    Route::get('/records/leaves/{id}/attachment', [\App\Http\Controllers\LeaveAttachmentController::class, 'show']);

    Route::prefix('records/{collection}')->group(function () {
        Route::get('/', [\App\Http\Controllers\RecordController::class, 'index']);
        Route::put('/{id}', [\App\Http\Controllers\RecordController::class, 'upsert']);
        Route::delete('/{id}', [\App\Http\Controllers\RecordController::class, 'destroy']);
    });

    Route::prefix('payroll')->group(function () {
        $c = \App\Http\Controllers\PayrollController::class;
        Route::get('/my', [$c, 'mine']);                                                  // slip gaji sendiri
        Route::get('/salaries', [$c, 'salaries'])->middleware('role:hr');
        Route::put('/salaries/{employeeId}', [$c, 'saveSalary'])->middleware('role:hr');
        Route::get('/', [$c, 'index'])->middleware('role:hr,finance');
        Route::post('/generate', [$c, 'generate'])->middleware('role:hr');
        Route::put('/items/{id}', [$c, 'updateItem'])->middleware('role:hr');
        Route::post('/items/{id}/pay', [$c, 'payItem'])->middleware('role:finance');
        Route::get('/{period}', [$c, 'show'])->middleware('role:hr,finance');
        Route::post('/{period}/approve', [$c, 'approve'])->middleware('role:hr');
        Route::post('/{period}/pay', [$c, 'pay'])->middleware('role:finance');
    });

    Route::get('/dashboard', [DashboardController::class, 'show']);

    Route::prefix('admin/cuti')->group(function () {
        Route::middleware('role:hr,atasan,c_level')->group(function () {
            Route::get('/queue', [AdminCutiController::class, 'queue']);
            Route::get('/', [AdminCutiController::class, 'index']);
            Route::get('/stats', [AdminCutiController::class, 'getStats']);
            Route::get('/master', [AdminCutiController::class, 'getMasterData']);
            Route::get('/master/filtered', [AdminCutiController::class, 'getFilteredMasterData']);
            Route::get('/master/division/{divisionId}/{userId}', [AdminCutiController::class, 'getMasterByDivision']);
            Route::put('/{id}/approval', [AdminCutiController::class, 'processApproval']);
            Route::get('/master/employee/{employeeId}', [AdminCutiController::class, 'getMasterByEmployee']);
            Route::get('/employee/{employeeId}/filtered', [AdminCutiController::class, 'getCutiByEmployeeFiltered']);
        });
    });

    Route::prefix('lembur')->group(function () {
        Route::get('/', [LemburanController::class, 'index'])->name('lembur.index');
        Route::get('/employee/{id}', [LemburanController::class, 'indexByKaryawan'])->name('lembur.indexByKaryawan');
        Route::get('/employee/all/{id}', [LemburanController::class, 'indexByKaryawanAll'])->name('lembur.indeBbyKaryawanAll');
        Route::post('/create', [LemburanController::class, 'store'])->name('lembur.store');
        Route::get('/{id}', [LemburanController::class, 'show'])->name('lembur.show');
        Route::put('/update/{id}', [LemburanController::class, 'update'])->name('lembur.update');
        Route::put('/status/{id}', [LemburanController::class, 'status'])->name('lembur.status');
        Route::delete('/delete/{id}', [LemburanController::class, 'destroy'])->name('lembur.destroy');

        Route::middleware('isNotStaff')->group(function () {
            Route::get('/master/data', [LemburanController::class, 'getAllLemburanMasters'])->name('lembur.master.all');
            Route::get('/master/filtered', [LemburanController::class, 'getAllLemburanMastersFiltered'])->name('master.filtered');
            Route::get('/master/division/{id}/{employee_id}', [LemburanController::class, 'getLemburanMasterByDivision'])->name('lembur.master.byDivision');
            Route::get('/master/{id}', [LemburanController::class, 'getLemburanMaster'])->name('lembur.master');
        });
    });

    Route::prefix('assets')->group(callback: function () {
        Route::get('/', [AssetController::class, 'index']);
        Route::post('/', [AssetController::class, 'store']);
        Route::get('/{id}', [AssetController::class, 'show']);
        Route::put('/{id}', [AssetController::class, 'update']);
        Route::delete('/{id}', [AssetController::class, 'destroy']);
        Route::post('{id}/approve', [AssetController::class, 'approve']);
        Route::post('{id}/reject', [AssetController::class, 'reject']);
    });

    // Direktori ringkas untuk semua pengguna yang login (penyetuju cuti dan sebagainya)
    Route::get('/directory', [EmployeeController::class, 'directory']);

    Route::prefix('employees')->group(callback: function () {
        Route::get('/', [EmployeeController::class, 'index'])->middleware('role:hr,c_level,admin');
        Route::get('/data', [EmployeeController::class, 'list'])->middleware('role:hr,atasan,c_level,admin');
        Route::get('/{id}', [EmployeeController::class, 'show']);
        Route::put('/{id}', [EmployeeController::class, 'update']);
        Route::put('/{id}/update-photo', [EmployeeController::class, 'updatePhoto']);
        // Admin mengganti posisi (peran) dan divisi karyawan; peran akun mengikuti posisi
        Route::put('/{id}/assignment', [EmployeeController::class, 'updateAssignment'])->middleware('role:admin');
        // CUT-08: kuota/saldo cuti hanya dikelola HR
        Route::put('/sisa-cuti/{id}', [EmployeeController::class, 'updateSisaCuti'])->middleware('role:hr');
        Route::post('/sisa-cuti/all', [EmployeeController::class, 'updateAllSisaCuti'])->middleware('role:hr');
        
        // HR dan Admin boleh menambah karyawan (sekaligus akun login)
        Route::post('/', [EmployeeController::class, 'store'])->middleware('role:hr,admin,c_level');

        Route::middleware(['isExecutive'])->group(function () {
            Route::delete('/{id}', [EmployeeController::class, 'destroy']);
        });
    });

    // Data induk divisi & jabatan: semua yang login boleh membaca (pilihan di form)
    Route::prefix('divisions')->group(callback: function () {
        Route::get('/', [DivisionController::class, 'index']);
        Route::get('/{id}', [DivisionController::class, 'show']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/', [DivisionController::class, 'store']);
            Route::put('/{id}', [DivisionController::class, 'update']);
            Route::delete('/{id}', [DivisionController::class, 'destroy']);
        });
    });

    Route::prefix('positions')->group(callback: function () {
        Route::get('/', [PositionController::class, 'index']);
        Route::get('/{id}', [PositionController::class, 'show']);
        Route::middleware('role:admin')->group(function () {
            Route::post('/', [PositionController::class, 'store']);
            Route::put('/{id}', [PositionController::class, 'update']);
            Route::delete('/{id}', [PositionController::class, 'destroy']);
        });
    });

    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index']);
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::put('/{id}/read', [NotificationController::class, 'markAsRead']);
        Route::put('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
        Route::delete('/{id}', [NotificationController::class, 'destroy']);
        Route::get('/recent', [NotificationController::class, 'recent']);
        Route::post('/bulk-destroy', [NotificationController::class, 'bulkDestroy']);
    });

    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/history', [AttendanceController::class, 'history'])->name('history');
        Route::get('/today', [AttendanceController::class, 'getTodayStatus'])->name('today');
        // Dipensiunkan: Clock In/Out aplikasi lewat /api/records/attendance
        Route::post('/check-in', [AttendanceController::class, 'retired'])->name('check-in');
        Route::post('/check-out', [AttendanceController::class, 'retired'])->name('check-out');
        Route::get('/report', [AttendanceController::class, 'getAttendanceReport'])->name('report');
        // ABS-09/10/11: rekap & export hanya Atasan (divisi sendiri) / HR (semua)
        Route::middleware('role:hr,atasan,c_level')->group(function () {
            Route::get('/recap', [AttendanceController::class, 'monthlyRecap'])->name('recap');
            Route::get('/export', [AttendanceController::class, 'exportAttendance'])->name('export');
        });
        Route::get('/{id}/photo', [AttendanceController::class, 'photo'])->name('photo');
        Route::get('/{id}', [AttendanceController::class, 'show'])->name('show');
        Route::delete('/{id}', [AttendanceController::class, 'destroy'])->name('destroy')->middleware('role:hr');
    });

    Route::get('/attendance-status-check', [AttendanceController::class, 'checkAttendanceStatus']);

    Route::prefix('admin/attendance')->name('admin.attendance.')->group(function () {
        Route::middleware('role:hr,atasan,c_level')->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\AdminAttendanceController::class, 'index'])->name('index');
            Route::get('/{id}', [App\Http\Controllers\Admin\AdminAttendanceController::class, 'show'])->name('show');
        });
    });

    // Kontrak kerja berisi data karyawan dan menghapusnya ikut menghapus karyawan: hanya HR/Admin
    Route::prefix('contracts')->middleware('role:hr,admin')->group(function () {
        Route::get('/', [ContractController::class, 'index']);
        Route::post('/', [ContractController::class, 'store']);
        Route::put('/{id}', [ContractController::class, 'update']);
        Route::delete('/{id}', [ContractController::class, 'destroy']);
        Route::post('/{id}/hide', [ContractController::class, 'hide']);
    });

    Route::prefix('loans')->group(function () {
        Route::get('/benefit-info', [LoanController::class, 'benefitInfo'])->name('loans.benefit-info'); // PIN-09
        Route::get('/tenor-limit', [LoanController::class, 'tenorLimit'])->name('loans.tenor-limit');
        Route::get('/employee', [LoanController::class, 'indexByKaryawan'])->name('loans.indexByKaryawan');
        Route::post('/', [LoanController::class, 'store'])->name('loans.store');
        // PIN-07: pemantauan semua pinjaman (C-level hanya yang menunggu tanda tangan)
        Route::get('/', [LoanController::class, 'index'])->name('loans.index')->middleware('role:hr,finance,c_level');
        Route::get('/{id}', [LoanController::class, 'show'])->name('loans.show');
        Route::get('/{id}/installments', [LoanController::class, 'installments'])->name('loans.installments');
        Route::put('/{id}/review', [LoanController::class, 'review'])->name('loans.review')->middleware('role:hr,finance,c_level');
        Route::put('/{id}', [LoanController::class, 'update'])->name('loans.update')->middleware('role:hr,finance');
        Route::put('/{id}/installments/{sequence}', [LoanController::class, 'updateInstallment'])->name('loans.installments.update')->middleware('role:finance'); // PIN-08
        Route::delete('/{id}', [LoanController::class, 'destroy'])->name('loans.destroy');
    });

    Route::get('/stats/{id}', [LemburanController::class, 'getStats'])->name('lembur.stats');

    Route::prefix('reports')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'getAttendanceReport']);
        
        Route::prefix('cuti')->middleware('role:hr,atasan,c_level')->group(function () {
            Route::get('/', [CutiController::class, 'reportCuti']);
            Route::get('/export', [CutiController::class, 'exportCutiReport']);
        });

        Route::prefix('lemburan')->group(function () {
            Route::get('/', [LemburanController::class, 'getReportGrouped']);
            Route::get('/details', [LemburanController::class, 'getReportDetails']);
            Route::get('/export', [LemburanController::class, 'exportLemburanReport']);
        });
    });
});
