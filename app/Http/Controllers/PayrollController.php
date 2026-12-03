<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;
use Throwable;

class PayrollController extends Controller
{
    public function index(): View
    {
        $employees = Employee::with(['department', 'designation'])->orderBy('name')->get();
        $payrolls = Payroll::with(['employee.department', 'employee.designation'])
            ->orderByDesc('payroll_id')
            ->get();

        return view('payrolls.index', [
            'employees' => $employees,
            'payrolls' => $payrolls,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'emp_id' => ['required', 'integer', 'exists:employees,emp_id'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0'],
            'overtime_rate' => ['nullable', 'numeric', 'min:0'],
            'overtime_pay' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employee = Employee::findOrFail($validated['emp_id']);

        $baseSalary = isset($validated['base_salary'])
            ? (float) $validated['base_salary']
            : (float) ($employee->salary ?? 0);

        $overtimeHours = (float) ($validated['overtime_hours'] ?? 0);
        $deductions = (float) ($validated['deductions'] ?? 0);

        if (isset($validated['overtime_pay'])) {
            $overtimePay = (float) $validated['overtime_pay'];
        } elseif (isset($validated['overtime_rate'])) {
            $overtimePay = $overtimeHours * (float) $validated['overtime_rate'];
        } else {
            $overtimePay = 0.00;
        }

        $netSalary = max(0, round($baseSalary + $overtimePay - $deductions, 2));

        try {
            Payroll::create([
                'emp_id' => $employee->emp_id,
                'base_salary' => round($baseSalary, 2),
                'overtime_hours' => round($overtimeHours, 2),
                'overtime_pay' => round($overtimePay, 2),
                'deductions' => round($deductions, 2),
                'net_salary' => $netSalary,
                'payment_status' => 'pending',
                'paid_at' => null,
            ]);
        } catch (QueryException | Throwable $e) {
            return Redirect::back()
                ->withInput()
                ->with('error', 'Unable to process payroll record. Please try again.');
        }

        return Redirect::back()
            ->with('success', 'Payroll record generated.');
    }

    public function markPaid(Payroll $payroll): RedirectResponse
    {
        try {
            $payroll->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);
        } catch (QueryException | Throwable $e) {
            return Redirect::back()
                ->with('error', 'Unable to update payment status.');
        }

        return Redirect::back()
            ->with('success', 'Payroll marked as paid.');
    }

    public function payslip(Payroll $payroll): View
    {
        $payroll->load(['employee.department', 'employee.designation']);

        return view('payrolls.payslip', [
            'payroll' => $payroll,
        ]);
    }
}