@extends('layout')

@section('content')
<div class="container">
    <div style="margin-bottom: 1.5rem;">
        <p style="text-transform: uppercase; letter-spacing: 0.08em; font-size: 0.75rem; color: #64748b; margin-bottom: 0.25rem;">
            Compensation &amp; Payslips
        </p>
        <h1 style="margin: 0;">Payroll Processing</h1>
        <p style="margin: 0.25rem 0 0; color: #64748b;">
            Automatically calculate weekly employee pay from time logs (1.5&times; overtime over 40 hrs, 6% tax deduction), mark payments as paid, and open payslips.
        </p>
    </div>

    @if(session('success'))
        <div class="alert alert-success" style="margin-bottom: 1rem;">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger" style="margin-bottom: 1rem;">{{ session('error') }}</div>
    @endif

    @if(auth()->user()->role === 'admin')
        <div class="card" style="padding: 1.25rem; margin-bottom: 1.5rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #e2e8f0;">
                <div>
                    <h2 style="margin: 0; font-size: 1.15rem;">Generate Weekly Payroll</h2>
                    <p style="margin: 0.25rem 0 0; color: #64748b; font-size: 0.9rem;">
                        Runs automatically every Sunday at 11:59 PM, or trigger on demand for all employees below.
                    </p>
                </div>

                <form method="POST" action="{{ route('payrolls.generate-weekly') }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Run Weekly Payroll Now</button>
                </form>
            </div>

            <form method="POST" action="{{ route('payrolls.store') }}" style="display: flex; gap: 1rem; align-items: flex-end; flex-wrap: wrap;">
                @csrf
                <div>
                    <label for="emp_id" style="display: block; margin-bottom: 0.35rem; font-weight: 600;">Employee</label>
                    <select name="emp_id" id="emp_id" required style="padding: 0.5rem; border: 1px solid #cbd5e1; border-radius: 6px; min-width: 220px;">
                        <option value="">Select an employee</option>
                        @foreach($employees as $employee)
                            <option value="{{ $employee->emp_id }}">
                                {{ $employee->name }} (${{ number_format((float) $employee->salary / 2080, 2) }}/hr)
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="week_start" style="display: block; margin-bottom: 0.35rem; font-weight: 600;">Week Of (Monday)</label>
                    <input type="date" name="week_start" id="week_start" value="{{ now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString() }}" style="padding: 0.45rem; border: 1px solid #cbd5e1; border-radius: 6px;">
                </div>

                <button type="submit" class="btn btn-secondary">Calculate Single Employee</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 1.25rem;">
        <h2 style="margin-top: 0; font-size: 1.15rem;">Payroll Records</h2>
        <div style="overflow-x: auto;">
            <table class="table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Employee</th>
                        <th>Base Pay</th>
                        <th>Overtime</th>
                        <th>Tax (6%)</th>
                        <th>Net Salary</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payrolls as $payroll)
                        <tr>
                            <td>#{{ $payroll->payroll_id }}</td>
                            <td>{{ $payroll->employee->name ?? 'N/A' }}</td>
                            <td>${{ number_format((float) $payroll->base_salary, 2) }}</td>
                            <td>${{ number_format((float) $payroll->overtime_pay, 2) }} ({{ number_format((float) $payroll->overtime_hours, 2) }} hrs)</td>
                            <td>${{ number_format((float) $payroll->deductions, 2) }}</td>
                            <td><strong>${{ number_format((float) $payroll->net_salary, 2) }}</strong></td>
                            <td>{{ ucfirst($payroll->payment_status) }}</td>
                            <td style="display: flex; gap: 0.5rem;">
                                @if(auth()->user()->role === 'admin' && $payroll->payment_status === 'pending')
                                    <form method="POST" action="{{ route('payrolls.pay', $payroll) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-success">Pay</button>
                                    </form>
                                @endif
                                <a href="{{ route('payrolls.payslip', $payroll) }}" class="btn btn-sm btn-outline-primary">Payslip</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align: center; color: #64748b;">No payroll records found yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
