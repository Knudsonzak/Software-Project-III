<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $payroll->payroll_id }}</title>
    <style>
        body { color: #1f2937; font-family: DejaVu Sans, sans-serif; font-size: 12px; }
        .header { border-bottom: 2px solid #1d4ed8; margin-bottom: 24px; padding-bottom: 12px; }
        h1 { color: #1d4ed8; font-size: 24px; margin: 0 0 6px; }
        h2 { font-size: 15px; margin: 24px 0 8px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #d1d5db; padding: 10px 8px; text-align: left; }
        th:last-child, td:last-child { text-align: right; }
        .total { font-size: 16px; font-weight: bold; }
        .muted { color: #6b7280; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Employee Payslip</h1>
        <div class="muted">Payroll record #{{ $payroll->payroll_id }}</div>
    </div>

    <table>
        <tr>
            <th>Employee</th>
            <td>{{ $payroll->employee?->name ?? 'Employee #' . $payroll->emp_id }}</td>
        </tr>
        <tr>
            <th>Department</th>
            <td>{{ $payroll->employee?->department?->department_name ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Designation</th>
            <td>{{ $payroll->employee?->designation?->designation_name ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Pay period</th>
            <td>
                @if ($payroll->week_start)
                    {{ $payroll->week_start->format('M j, Y') }} – {{ $payroll->week_start->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)->format('M j, Y') }}
                @else
                    Not specified
                @endif
            </td>
        </tr>
        <tr>
            <th>Payment status</th>
            <td>{{ strtoupper($payroll->payment_status) }}</td>
        </tr>
        @if ($payroll->paid_at)
            <tr>
                <th>Paid at</th>
                <td>{{ $payroll->paid_at->format('M j, Y g:i A') }}</td>
            </tr>
        @endif
    </table>

    <h2>Pay breakdown</h2>
    <table>
        <tr>
            <th>Regular pay</th>
            <td>${{ number_format((float) $payroll->base_salary, 2) }}</td>
        </tr>
        <tr>
            <th>Overtime pay ({{ number_format((float) $payroll->overtime_hours, 2) }} hours at 1.5×)</th>
            <td>${{ number_format((float) $payroll->overtime_pay, 2) }}</td>
        </tr>
        <tr>
            <th>Tax deduction (6%)</th>
            <td>-${{ number_format((float) $payroll->deductions, 2) }}</td>
        </tr>
        <tr class="total">
            <th>Net pay</th>
            <td>${{ number_format((float) $payroll->net_salary, 2) }}</td>
        </tr>
    </table>
</body>
</html>
