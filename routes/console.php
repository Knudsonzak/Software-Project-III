<?php

use App\Http\Controllers\PayrollController;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('payroll:generate-weekly', function () {
    $weekStart = now()->startOfWeek(Carbon::MONDAY)->subWeek();
    $controller = app(PayrollController::class);
    $created = 0;

    Employee::where('role', 'employee')->each(function (Employee $employee) use ($controller, $weekStart, &$created) {
        if ($controller->createWeeklyPayrollForEmployee($employee, $weekStart) !== null) {
            $created++;
        }
    });

    $this->info("Weekly payroll generated for {$created} employee(s) ({$weekStart->toDateString()}).");
})->purpose('Automatically calculate weekly payroll from time logs with 1.5x overtime and 6% tax deduction');

Schedule::command('payroll:generate-weekly')->weeklyOn(1, '00:05')->withoutOverlapping();
