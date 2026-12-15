<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\TimeLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PayrollController extends Controller
{
    public const STANDARD_WEEKLY_HOURS = 40.0;

    public const OVERTIME_MULTIPLIER = 1.5;

    public const TAX_RATE = 0.06;

    public function index()
    {
        $today = today();
        $employees = Employee::with(['department', 'designation'])->orderBy('name')->get();
        $payrolls = Payroll::with(['employee.department', 'employee.designation'])
            ->orderByDesc('payroll_id')
            ->get();

        return view('payrolls.index', [
            'employees' => $employees,
            'payrolls' => $payrolls,
            'monthPayroll' => (float) Payroll::query()
                ->where('payment_status', 'paid')
                ->whereYear('paid_at', $today->year)
                ->whereMonth('paid_at', $today->month)
                ->sum('net_salary'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'emp_id' => ['required', 'integer', 'exists:employees,emp_id'],
            'week_start' => ['nullable', 'date'],
            'single_week_start' => ['nullable', 'date'],
        ]);

        $employee = Employee::findOrFail($validated['emp_id']);
        $rawWeek = $validated['single_week_start'] ?? $validated['week_start'] ?? null;
        $weekStart = $rawWeek
            ? Carbon::parse($rawWeek)->startOfWeek(Carbon::MONDAY)
            : now()->startOfWeek(Carbon::MONDAY)->subWeek();

        if (! $weekStart->lt(now()->startOfWeek(Carbon::MONDAY))) {
            return Redirect::back()
                ->withInput()
                ->withErrors([
                    isset($validated['single_week_start']) ? 'single_week_start' : 'week_start' => 'Payroll can only be generated for a completed week.',
                ]);
        }

        try {
            $payroll = $this->createWeeklyPayrollForEmployee($employee, $weekStart);
        } catch (QueryException|Throwable $e) {
            return Redirect::back()
                ->withInput()
                ->with('error', 'Unable to process payroll record. Please try again.');
        }

        if ($payroll === null) {
            return Redirect::back()
                ->with('error', "Payroll for {$employee->name} has already been generated for this week.");
        }

        return Redirect::back()
            ->with('success', "Weekly payroll calculated for {$employee->name}.");
    }

    public function generateWeekly(Request $request): RedirectResponse
    {
        $request->validate([
            'week_start' => ['nullable', 'date'],
        ]);

        $weekStart = $request->filled('week_start')
            ? Carbon::parse($request->input('week_start'))->startOfWeek(Carbon::MONDAY)
            : now()->startOfWeek(Carbon::MONDAY)->subWeek();

        if (! $weekStart->lt(now()->startOfWeek(Carbon::MONDAY))) {
            return Redirect::back()
                ->withInput()
                ->withErrors(['week_start' => 'Payroll can only be generated for a completed week.']);
        }

        $employees = Employee::where('role', 'employee')->get();
        $created = 0;

        foreach ($employees as $employee) {
            if ($this->createWeeklyPayrollForEmployee($employee, $weekStart) !== null) {
                $created++;
            }
        }

        return Redirect::back()
            ->with('success', "Weekly payroll generated for {$created} employee(s).");
    }

    public function createWeeklyPayrollForEmployee(Employee $employee, Carbon $weekStart): ?Payroll
    {
        $start = $weekStart->copy()->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY);
        $weekStartDate = $start->toDateString();

        $alreadyGenerated = Payroll::where('emp_id', $employee->emp_id)
            ->whereDate('week_start', $weekStartDate)
            ->exists();

        if ($alreadyGenerated) {
            return null;
        }

        $weeklyTotals = TimeLog::weeklyHoursFor(
            $employee->emp_id,
            $start->copy()->startOfDay(),
            $end->copy()->addSecond()
        );
        $totalHours = (float) ($weeklyTotals->get($start->toDateString()) ?? 0.0);

        $annualSalary = (float) ($employee->salary ?? 0);
        $hourlyRate = $annualSalary > 0 ? ($annualSalary / 2080) : 0.0;

        $regularHours = min($totalHours, self::STANDARD_WEEKLY_HOURS);
        $overtimeHours = max(0.0, $totalHours - self::STANDARD_WEEKLY_HOURS);

        $basePay = round($regularHours * $hourlyRate, 2);
        $overtimePay = round($overtimeHours * ($hourlyRate * self::OVERTIME_MULTIPLIER), 2);
        $grossPay = round($basePay + $overtimePay, 2);
        $deductions = round($grossPay * self::TAX_RATE, 2);
        $netSalary = max(0.0, round($grossPay - $deductions, 2));

        return Payroll::create([
            'emp_id' => $employee->emp_id,
            'week_start' => $weekStartDate,
            'base_salary' => $basePay,
            'overtime_hours' => round($overtimeHours, 2),
            'overtime_pay' => $overtimePay,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'payment_status' => 'pending',
            'paid_at' => null,
        ]);
    }

    public function markPaid(Payroll $payroll): RedirectResponse
    {
        try {
            $payroll->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);
        } catch (QueryException|Throwable $e) {
            return Redirect::back()
                ->with('error', 'Unable to update payment status.');
        }

        return Redirect::back()
            ->with('success', 'Payroll marked as paid.');
    }

    public function payslip(Payroll $payroll): Response
    {
        $payroll->load(['employee.department', 'employee.designation']);
        $periodDate = $payroll->week_start ?? $payroll->created_at;
        $filename = $periodDate
            ? 'payslip-'.$periodDate->format('Y-m-d').'.pdf'
            : "payslip-{$payroll->payroll_id}.pdf";

        return Pdf::loadView('payrolls.pdf', ['payroll' => $payroll])
            ->setPaper('a4')
            ->download($filename);
    }
}
