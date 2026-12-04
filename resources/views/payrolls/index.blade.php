@extends('layout')

@section('title', 'Payroll Processing')

@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">Compensation &amp; Payslips</p>
            <h1>Payroll Processing</h1>
            <p class="page-description">Calculate employee pay, mark payments as paid, and open payslips.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="notice notice-error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (auth()->check() && auth()->user()->role === 'admin')
        <section class="card" aria-label="Process payroll form">
            <h2>Generate Payroll</h2>
            <form action="{{ route('payrolls.store') }}" method="POST">
                @csrf

                <div class="form-group">
                    <label for="emp_id">Employee</label>
                    <select id="emp_id" name="emp_id" required>
                        <option value="">Select an employee</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->emp_id }}" {{ (string) old('emp_id') === (string) $emp->emp_id ? 'selected' : '' }}>
                                {{ $emp->name }} (Base: ${{ number_format((float) ($emp->salary ?? 0), 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="base_salary">Base Salary Override (Optional)</label>
                    <input id="base_salary" name="base_salary" type="number" step="0.01" min="0" value="{{ old('base_salary') }}">
                </div>

                <div class="form-group">
                    <label for="overtime_hours">Overtime Hours</label>
                    <input id="overtime_hours" name="overtime_hours" type="number" step="0.01" min="0" value="{{ old('overtime_hours', 0) }}">
                </div>

                <div class="form-group">
                    <label for="overtime_rate">Overtime Hourly Rate</label>
                    <input id="overtime_rate" name="overtime_rate" type="number" step="0.01" min="0" value="{{ old('overtime_rate', 0) }}">
                </div>

                <div class="form-group">
                    <label for="deductions">Deductions</label>
                    <input id="deductions" name="deductions" type="number" step="0.01" min="0" value="{{ old('deductions', 0) }}">
                </div>

                <button class="button button-primary" type="submit">Generate Payroll</button>
            </form>
        </section>
    @endif

    <section class="card" aria-label="Payroll records">
        <h2>Payroll Records</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Employee</th>
                        <th scope="col">Base Salary</th>
                        <th scope="col">Overtime</th>
                        <th scope="col">Deductions</th>
                        <th scope="col">Net Salary</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payrolls as $payroll)
                        <tr>
                            <td>#{{ $payroll->payroll_id }}</td>
                            <td>{{ $payroll->employee?->name ?? ('Employee #' . $payroll->emp_id) }}</td>
                            <td>${{ number_format((float) $payroll->base_salary, 2) }}</td>
                            <td>${{ number_format((float) $payroll->overtime_pay, 2) }} ({{ $payroll->overtime_hours }} hrs)</td>
                            <td>${{ number_format((float) $payroll->deductions, 2) }}</td>
                            <td><strong>${{ number_format((float) $payroll->net_salary, 2) }}</strong></td>
                            <td><span class="badge">{{ ucfirst($payroll->payment_status) }}</span></td>
                            <td>
                                <a href="{{ route('payrolls.payslip', $payroll) }}">Payslip</a>
                                @if (auth()->check() && auth()->user()->role === 'admin' && $payroll->payment_status !== 'paid')
                                    <form action="{{ route('payrolls.pay', $payroll) }}" method="POST" style="display:inline;">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Mark Paid</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty-state">No payroll records found yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection