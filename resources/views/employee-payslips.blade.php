<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Payslips | SmartHR</title>
    @vite(['resources/css/app.css', 'resources/css/employee-dashboard.css'])
</head>
<body class="employee-portal">
    <div class="employee-shell">
        @include('partials.employee-sidebar')

        <main class="employee-main">
            <header class="employee-header">
                <div>
                    <h1>My Payslips</h1>
                    <p>Your weekly payroll history</p>
                </div>
            </header>

            <section class="employee-card">
                <div class="employee-table-wrap">
                    <table class="employee-table">
                        <thead>
                            <tr>
                                <th scope="col">Pay period</th>
                                <th scope="col">Net pay</th>
                                <th scope="col">Status</th>
                                <th scope="col">Payslip</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payrolls as $payroll)
                                <tr>
                                    <td>
                                        @if ($payroll->week_start)
                                            {{ $payroll->week_start->format('M j, Y') }} – {{ $payroll->week_start->copy()->endOfWeek(\Carbon\Carbon::SUNDAY)->format('M j, Y') }}
                                        @else
                                            Period not specified
                                        @endif
                                    </td>
                                    <td>${{ number_format((float) $payroll->net_salary, 2) }}</td>
                                    <td><span class="employee-status employee-status-{{ $payroll->payment_status }}">{{ ucfirst($payroll->payment_status) }}</span></td>
                                    <td>
                                        @if ($payroll->payment_status === 'paid')
                                            <a class="employee-leave-link" href="{{ route('my-payslips.download', $payroll) }}">Download PDF</a>
                                        @else
                                            <span class="employee-subtle">Available after payment</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="employee-empty">No payslips yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
