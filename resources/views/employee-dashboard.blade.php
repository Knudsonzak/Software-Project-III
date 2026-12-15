<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee Dashboard | SmartHR</title>
    @vite(['resources/css/app.css', 'resources/css/employee-dashboard.css'])
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="employee-portal">
    <div class="employee-shell">
        @include('partials.employee-sidebar')

        <main class="employee-main">
            <header class="employee-header">
                <div>
                    <h1>Hey, {{ auth()->user()->name }}!</h1>
                    <p>Your work overview &middot; {{ now()->format('F j, Y') }}</p>
                </div>
                <form method="POST" action="{{ route($activeLog ? 'clock-out' : 'clock-in') }}">
                    @csrf
                    <button class="employee-clock-button {{ $activeLog ? 'is-clocked-in' : '' }}" type="submit">
                        {{ $activeLog ? 'Clock out' : 'Clock in' }}
                    </button>
                </form>
            </header>

            @if (session('success'))
                <div class="notice notice-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="notice notice-error" role="alert">{{ session('error') }}</div>
            @endif

            <div class="employee-grid">
                <section class="employee-card employee-attendance" aria-labelledby="hours-title">
                    <div class="employee-card-heading">
                        <div>
                            <h2 id="hours-title">Hours worked</h2>
                            <p>Last 7 days</p>
                        </div>
                        <span class="employee-legend"><span></span> Hours worked</span>
                    </div>
                    <div class="employee-total">{{ number_format($monthHours, 1) }} <span>hrs</span></div>
                    <p class="employee-subtle">Worked this month</p>
                    @php($maxHours = max(1, $weekly->max('hours')))
                    <div class="employee-bar-chart" aria-label="Hours worked over the last seven days">
                        @foreach ($weekly as $day)
                            <div class="employee-bar-column">
                                <span class="employee-bar-value">{{ number_format($day['hours'], 1) }}</span>
                                <div class="employee-bar-track">
                                    <div class="employee-bar" style="height: {{ $day['hours'] / $maxHours * 100 }}%" title="{{ $day['date'] }}: {{ number_format($day['hours'], 1) }} hours"></div>
                                </div>
                                <span class="employee-bar-label">{{ $day['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="employee-footnote">Hours are shown on the day you clocked in, less recorded breaks.</p>
                </section>

                <section class="employee-card employee-tracker" aria-labelledby="tracker-title">
                    <div class="employee-card-heading">
                        <h2 id="tracker-title">Time tracker</h2>
                        <span class="employee-status {{ $activeLog ? 'is-clocked-in' : '' }}">{{ $activeLog ? 'Clocked in' : 'Off the clock' }}</span>
                    </div>
                    <div class="employee-gauge" aria-label="{{ $activeLog ? 'Current session elapsed time' : 'Not clocked in' }}">
                        <div class="employee-gauge-center">
                            <strong id="session-stopwatch" @if ($activeLog) data-clock-in="{{ \Carbon\Carbon::parse($activeLog->clock_in)->toIso8601String() }}" @endif>00:00:00</strong>
                            <span>hours : minutes : seconds</span>
                        </div>
                    </div>
                    <div class="employee-tracker-details">
                        <span>Current session</span>
                        <strong>{{ $activeLog ? 'Since ' . \Carbon\Carbon::parse($activeLog->clock_in, 'UTC')->setTimezone(config('app.display_timezone'))->format('M j, g:i A') : 'Not clocked in' }}</strong>
                    </div>
                    <p class="employee-subtle" id="clock-unavailable">{{ $activeLog ? 'Your timer updates while you are clocked in.' : 'Clock in to start your work timer.' }}</p>
                </section>

                <section class="employee-card employee-schedule" aria-labelledby="schedule-title">
                    <div class="employee-card-heading">
                        <div>
                            <h2 id="schedule-title">My Schedule</h2>
                            <p>Upcoming planned shifts</p>
                        </div>
                    </div>
                    <div class="employee-table-wrap">
                        <table class="employee-table">
                            <thead><tr><th scope="col">Date</th><th scope="col">Shift</th><th scope="col">Hours</th></tr></thead>
                            <tbody>
                                @forelse ($upcomingShifts as $shift)
                                    <tr>
                                        <td>{{ $shift->work_date->format('D, M j, Y') }}</td>
                                        <td>{{ $shift->name }}</td>
                                        <td>
                                            {{ $shift->expected_start->format('h:i A') }} &ndash; {{ $shift->expected_end->format('h:i A') }}
                                            @if ($shift->ends_next_day)<span class="employee-status">Ends next day</span>@endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="employee-empty">No upcoming shifts are scheduled.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="employee-card employee-leaves" aria-labelledby="leave-title">
                    <div class="employee-card-heading">
                        <div>
                            <h2 id="leave-title">My leave requests</h2>
                            <p>Recent requests</p>
                        </div>
                        <div class="employee-leave-actions">
                            <span class="employee-count">{{ $pendingLeaves }} pending</span>
                            <a class="employee-leave-link" href="{{ route('leaves.index') }}">Request leave</a>
                        </div>
                    </div>
                    <div class="employee-table-wrap">
                        <table class="employee-table">
                            <thead><tr><th scope="col">Leave type</th><th scope="col">Dates</th><th scope="col">Status</th></tr></thead>
                            <tbody>
                                @forelse ($leaves as $leave)
                                    <tr>
                                        <td>{{ $leave->leave_type }}</td>
                                        <td>{{ \Carbon\Carbon::parse($leave->start_date)->format('M j, Y') }} &ndash; {{ \Carbon\Carbon::parse($leave->end_date)->format('M j, Y') }}</td>
                                        <td><span class="employee-status employee-status-{{ $leave->status }}">{{ ucfirst($leave->status) }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="employee-empty">No leave requests yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="employee-card employee-payroll" aria-labelledby="payroll-title">
                    <div class="employee-card-heading">
                        <div>
                            <h2 id="payroll-title">Recent payslips</h2>
                            <p>Your latest payroll records</p>
                        </div>
                        <a class="employee-leave-link" href="{{ route('my-payslips.index') }}">My Payslips</a>
                    </div>
                    @forelse ($payroll as $pay)
                        <div class="employee-pay-row">
                            <div>
                                <strong>${{ number_format($pay->net_salary, 2) }}</strong>
                                <span>{{ isset($pay->week_start) && $pay->week_start ? \Carbon\Carbon::parse($pay->week_start)->format('M j, Y') : (isset($pay->created_at) ? \Carbon\Carbon::parse($pay->created_at)->format('M j, Y') : 'N/A') }}</span>
                            </div>
                            <span class="employee-status employee-status-{{ $pay->payment_status }}">{{ ucfirst($pay->payment_status) }}</span>
                        </div>
                    @empty
                        <p class="employee-empty">No payroll records yet.</p>
                    @endforelse
                </section>
            </div>
        </main>
    </div>
    <script>
        const stopwatch = document.getElementById('session-stopwatch');
        const clockInTime = stopwatch?.dataset.clockIn;

        if (clockInTime) {
            const startedAt = new Date(clockInTime).getTime();

            const updateStopwatch = () => {
                const totalSeconds = Math.max(0, Math.floor((Date.now() - startedAt) / 1000));
                const hours = String(Math.floor(totalSeconds / 3600)).padStart(2, '0');
                const minutes = String(Math.floor((totalSeconds % 3600) / 60)).padStart(2, '0');
                const seconds = String(totalSeconds % 60).padStart(2, '0');
                stopwatch.textContent = `${hours}:${minutes}:${seconds}`;
            };

            updateStopwatch();
            setInterval(updateStopwatch, 1000);
        }
    </script>
</body>
</html>
