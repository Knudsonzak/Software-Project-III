<?php

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminLeaveController;
use App\Http\Controllers\AdminPasswordResetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeePortalController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\TimeLogController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('login');
})->name('login');

Route::post('/login', [AuthController::class, 'login'])->name('signin');

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/forgot-password', [AuthController::class, 'showPasswordReset'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'requestPasswordReset'])->name('password.email');
});

Route::middleware(['auth', 'prevent-back-history'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/clock-in', [TimeLogController::class, 'clockIn'])->name('clock-in');
    Route::post('/clock-out', [TimeLogController::class, 'clockOut'])->name('clock-out');
    Route::post('/profile/picture', [EmployeeController::class, 'updateOwnPicture'])->name('profile.picture.update');
    Route::get('/timesheet', [EmployeePortalController::class, 'timesheet'])->name('timesheet');
    Route::middleware('admin')->group(function () {
        Route::get('/admin/password-reset-requests', [AdminPasswordResetController::class, 'index'])->name('admin.password-reset-requests.index');
        Route::post('/admin/password-reset-requests/{requestId}/approve', [AdminPasswordResetController::class, 'approve'])->name('admin.password-reset-requests.approve');
        Route::post('/admin/password-reset-requests/{requestId}/reject', [AdminPasswordResetController::class, 'reject'])->name('admin.password-reset-requests.reject');
        Route::get('/admin/leaves', [AdminLeaveController::class, 'index'])->name('admin.leaves.index');
        Route::patch('/admin/leaves/{leaveForm}/approve', [AdminLeaveController::class, 'approve'])->name('admin.leaves.approve');
        Route::patch('/admin/leaves/{leaveForm}/reject', [AdminLeaveController::class, 'reject'])->name('admin.leaves.reject');
        Route::patch('/admin/leaves/{leaveForm}/status', [AdminLeaveController::class, 'updateStatus'])->name('admin.leaves.status');
        Route::get('/admin/attendance', [TimeLogController::class, 'index'])->name('admin.attendance.index');
        Route::patch('/admin/attendance/{timeLog}/approve', [TimeLogController::class, 'approve'])->name('admin.attendance.approve');
        Route::patch('/admin/attendance/{timeLog}/reject', [TimeLogController::class, 'reject'])->name('admin.attendance.reject');
        Route::patch('/admin/attendance/{timeLog}/pending', [TimeLogController::class, 'returnToPending'])->name('admin.attendance.pending');
        Route::get('/admin/shifts/{shift}/delete', [ShiftController::class, 'confirmDelete'])->name('admin.shifts.confirm-delete');
        Route::resource('admin/shifts', ShiftController::class)
            ->except('show')
            ->parameters(['shifts' => 'shift'])
            ->names('admin.shifts');

        Route::resource('employees', EmployeeController::class)
            ->except(['show'])
            ->parameters(['employees' => 'employee']);

        Route::get('/payrolls', [PayrollController::class, 'index'])->name('payrolls.index');
        Route::get('/payrolls/{payroll}/payslip', [PayrollController::class, 'payslip'])->name('payrolls.payslip');
        Route::post('/payrolls', [PayrollController::class, 'store'])->name('payrolls.store');
        Route::post('/payrolls/generate-weekly', [PayrollController::class, 'generateWeekly'])->name('payrolls.generate-weekly');
        Route::patch('/payrolls/{payroll}/pay', [PayrollController::class, 'markPaid'])->name('payrolls.pay');
    });

    Route::resource('employees', EmployeeController::class)
        ->only(['show'])
        ->parameters(['employees' => 'employee']);

    Route::get('/my-payslips', [EmployeePortalController::class, 'myPayslips'])->name('my-payslips.index');
    Route::get('/my-payslips/{payroll}/download', [EmployeePortalController::class, 'downloadPayslip'])->name('my-payslips.download');

    Route::get('/dashboard', function () {
        return auth()->user()->role === 'admin'
            ? app(AdminDashboardController::class)->index(request())
            : app(EmployeePortalController::class)->index(request());
    })->name('dashboard');

    Route::get('/leaves', [LeaveRequestController::class, 'index'])->name('leaves.index');
    Route::post('/leaves', [LeaveRequestController::class, 'store'])->name('leaves.store');

});
