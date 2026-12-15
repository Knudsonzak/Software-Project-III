<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Timesheet | SmartHR</title>
    @vite(['resources/css/app.css', 'resources/css/employee-dashboard.css'])
</head>
<body class="employee-portal">
    <div class="employee-shell">
        @include('partials.employee-sidebar')
        <main class="employee-main">
            <header class="employee-header">
                <div>
                    <h1>Timesheet &amp; Attendance Calendar</h1>
                    <p>Your time entries and completed hours</p>
                </div>
            </header>

            <section class="employee-card timesheet-calendar" aria-labelledby="calendar-title">
                <div class="employee-card-heading timesheet-heading">
                    <div>
                        <h2 id="calendar-title">{{ $month->format('F Y') }}</h2>
                        <p>Weeks run Monday through Sunday.</p>
                    </div>
                    <nav class="timesheet-navigation" aria-label="Calendar months">
                        <a href="{{ route('timesheet', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}">Previous month</a>
                        <a href="{{ route('timesheet', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}">Next month</a>
                    </nav>
                </div>
                <div class="employee-table-wrap">
                    <table class="timesheet-calendar-table">
                        <thead>
                            <tr>
                                @foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day)
                                    <th scope="col">{{ $day }}</th>
                                @endforeach
                                <th scope="col">Week total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @for ($week = $calendarStart->copy(); $week->lt($calendarEnd); $week->addWeek())
                                <tr>
                                    @for ($offset = 0; $offset < 7; $offset++)
                                        @php($day = $week->copy()->addDays($offset))
                                        <td class="{{ $day->month !== $month->month ? 'timesheet-other-month' : '' }}">
                                            <time datetime="{{ $day->toDateString() }}">{{ $day->format('M j') }}</time>
                                            <span class="timesheet-worked-hours">{{ $dailyHours->has($day->toDateString()) ? number_format($dailyHours->get($day->toDateString()), 2) . ' hrs' : '—' }}</span>
                                            @foreach ($scheduledShifts->get($day->toDateString(), collect()) as $shift)
                                                <span class="timesheet-planned-shift">
                                                    <strong>{{ $shift->name }}</strong>
                                                    {{ $shift->expected_start->format('g:i A') }} &ndash; {{ $shift->expected_end->format('g:i A') }}
                                                    @if ($shift->ends_next_day)<small>Ends next day</small>@endif
                                                </span>
                                            @endforeach
                                        </td>
                                    @endfor
                                    <td class="timesheet-week-total">{{ number_format($weeklyHours->get($week->toDateString(), 0), 2) }} hrs</td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                <p class="employee-footnote">Planned shift times are shown for your assigned schedule. Completed hours are divided by the actual dates they cover, less breaks; overnight shifts count toward both dates.</p>
            </section>

            <section class="employee-card timesheet-entries" aria-labelledby="entries-title">
                <div class="employee-card-heading">
                    <div>
                        <h2 id="entries-title">Time entries</h2>
                        <p>{{ $month->format('F Y') }}</p>
                    </div>
                </div>
                <div class="employee-table-wrap">
                    <table class="employee-table timesheet-entries-table">
                        <thead>
                            <tr><th scope="col">Clock in</th><th scope="col">Clock out</th><th scope="col">Break</th><th scope="col">Hours</th><th scope="col">Status</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($logs as $log)
                                <tr>
                                    <td>{{ $log->clock_in->copy()->setTimezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</td>
                                    <td>{{ $log->clock_out ? $log->clock_out->copy()->setTimezone(config('app.display_timezone'))->format('M j, Y g:i A') : 'In progress' }}</td>
                                    <td>{{ $log->break_minutes }} min</td>
                                    <td>{{ $log->clock_out ? number_format($log->completedHours(), 2) : '—' }}</td>
                                    <td>
                                        @if ($log->attendance_status === 'late')
                                            <span class="employee-attendance-badge is-late">Late &middot; {{ $log->minutes_late }} min</span>
                                        @elseif ($log->attendance_status === 'on_time')
                                            <span class="employee-attendance-badge is-on-time">On Time</span>
                                        @elseif ($log->attendance_status === 'wrong_day')
                                            <span class="employee-attendance-badge is-wrong-day">Wrong day</span>
                                        @else
                                            <span class="employee-attendance-badge is-unscheduled">Unscheduled</span>
                                        @endif
                                        <span class="employee-status">{{ $log->clock_out ? ucfirst($log->status) : 'In progress' }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="employee-empty">No time entries for this month.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
