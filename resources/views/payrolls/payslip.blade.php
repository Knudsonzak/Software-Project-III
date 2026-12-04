@extends('layout')

@section('title', 'Payslip #' . $payroll->payroll_id)

@section('content')
    <style>
        @media print {
            .sidebar, .no-print, nav, footer {
                display: none !important;
            }
            .payslip-card {
                box-shadow: none !important;
                border: 1px solid #000 !important;
            }
        }
    </style>

    <div class="page-heading no-print">
        <div>
            <p class="eyebrow">Payslip Statement</p>
            <h1>Payslip #{{ $payroll->payroll_id }}</h1>
            <p class="page-description">Generated {{ optional($payroll->created_at)->format('M j, Y') ?? now()->format('M j, Y') }}</p>
        </div>
        <div>
            <button type="button" class="button button-primary" onclick="window.print()">Download / Print PDF</button>
            <a href="{{ route('payrolls.index') }}">Back to Payrolls</a>
        </div>
    </div>

    <section class="card payslip-card" aria-label="Employee Payslip">
        <h2>SmartHR Employee Payslip</h2>
        <p><strong>Employee:</strong> {{ $payroll->employee?->name ?? ('Employee #' . $payroll->emp_id) }}</p>
        <p><strong>Department:</strong> {{ $payroll->employee?->department?->name ?? 'N/A' }}</p>
        <p><strong>Designation:</strong> {{ $payroll->employee?->designation?->title ?? $payroll->employee?->designation?->name ?? 'N/A' }}</p>
        <p><strong>Status:</strong> {{ strtoupper($payroll->payment_status) }}</p>
        @if ($payroll->paid_at)
            <p><strong>Paid Date:</strong> {{ $payroll->paid_at->format('M j, Y g:i A') }}</p>
        @endif

        <hr>

        <p><strong>Base Salary:</strong> ${{ number_format((float) $payroll->base_salary, 2) }}</p>
        <p><strong>Overtime ({{ $payroll->overtime_hours }} hrs):</strong> ${{ number_format((float) $payroll->overtime_pay, 2) }}</p>
        <p><strong>Deductions:</strong> -${{ number_format((float) $payroll->deductions, 2) }}</p>
        <h3><strong>Net Pay:</strong> ${{ number_format((float) $payroll->net_salary, 2) }}</h3>
    </section>
@endsection