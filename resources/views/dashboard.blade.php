@extends('layout')

@section('title', 'Admin Dashboard')

@section('content')
    <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <div class="small-muted">ADMIN OVERVIEW</div>
            <h1 class="fw-bold mb-1">Workforce Dashboard</h1>
            <div class="small-muted">Live database overview &middot; {{ now()->format('F j, Y') }}</div>
        </div>
        <div class="admin-dashboard-actions">
            <a class="button button-outline" href="{{ route('admin.attendance.index') }}">View attendance</a>
            <a class="button button-outline" href="{{ route('admin.shifts.index') }}">Manage shifts</a>
            <a class="button button-primary" href="{{ route('admin.leaves.index') }}">Review leave requests</a>
        </div>
    </div>

    <div class="row g-4 mb-4 admin-metrics">
        <div class="col-md-4">
            <div class="stat">
                <div class="hint">Total employees</div>
                <div class="num">{{ $employeeCount }}</div>
                <div class="hint">Employee accounts</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat">
                <div class="hint">Present today</div>
                <div class="num">{{ $present }}</div>
                <div class="hint">Employees with a clock-in today</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat">
                <div class="hint">Absent today</div>
                <div class="num">{{ $absent }}</div>
                <div class="hint">Employees not clocked in today</div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <section class="panel">
                @php
                    $dashboardRangeQuery = request()->except(['range', 'reference_date', 'page']);
                @endphp
                <div class="attendance-range-toolbar mb-3">
                    <div class="d-flex flex-column gap-2">
                        <h2 class="mb-0">Attendance trend</h2>
                        <div class="attendance-range-label mt-0">{{ $rangeLabel }}</div>
                    </div>
                    <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                        <div class="btn-group attendance-range-selector" role="group" aria-label="Attendance chart timeframe">
                            @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $rangeOption => $rangeName)
                                <a
                                    class="btn btn-sm {{ $range === $rangeOption ? 'btn-primary' : 'btn-outline-primary' }}"
                                    href="{{ route('dashboard', $dashboardRangeQuery + ['range' => $rangeOption, 'reference_date' => $referenceDate]) }}"
                                    @if ($range === $rangeOption) aria-current="true" @endif
                                >{{ $rangeName }}</a>
                            @endforeach
                        </div>
                        <nav class="attendance-period-navigation" aria-label="Attendance chart period navigation">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('dashboard', $dashboardRangeQuery + ['range' => $range, 'reference_date' => $prevDate]) }}">
                                <span aria-hidden="true">&lt;</span> Previous
                            </a>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('dashboard', $dashboardRangeQuery + ['range' => $range, 'reference_date' => $todayDate]) }}">Today</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('dashboard', $dashboardRangeQuery + ['range' => $range, 'reference_date' => $nextDate]) }}">
                                Next <span aria-hidden="true">&gt;</span>
                            </a>
                        </nav>
                    </div>
                </div>
                <div class="chart-wrap"><canvas id="attendanceChart" aria-label="Attendance trend for {{ $rangeLabel }}" role="img"></canvas></div>
            </section>
        </div>
        <div class="col-xl-5">
            <section class="panel">
                <h2>Employees by department</h2>
                <div class="chart-wrap"><canvas id="departmentChart" aria-label="Employee distribution by department" role="img"></canvas></div>
            </section>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <section class="panel">
                @php
                    $payrollRangeQuery = request()->except(['payroll_range', 'payroll_reference_date', 'page']);
                @endphp
                <div class="attendance-range-toolbar mb-3">
                    <div class="d-flex flex-column gap-2">
                        <h2 class="mb-0">Net payroll entries</h2>
                        <div class="attendance-range-label mt-0">{{ $payrollRangeLabel }}</div>
                    </div>
                    <div class="d-flex flex-column align-items-start align-items-md-end gap-2">
                        <div class="btn-group attendance-range-selector" role="group" aria-label="Payroll chart timeframe">
                            @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month', 'year' => 'Year'] as $rangeOption => $rangeName)
                                <a
                                    class="btn btn-sm {{ $payrollRange === $rangeOption ? 'btn-primary' : 'btn-outline-primary' }}"
                                    href="{{ route('dashboard', $payrollRangeQuery + ['payroll_range' => $rangeOption, 'payroll_reference_date' => $payrollReferenceDate]) }}"
                                    @if ($payrollRange === $rangeOption) aria-current="true" @endif
                                >{{ $rangeName }}</a>
                            @endforeach
                        </div>
                        <nav class="attendance-period-navigation" aria-label="Payroll chart period navigation">
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('dashboard', $payrollRangeQuery + ['payroll_range' => $payrollRange, 'payroll_reference_date' => $payrollPrevDate]) }}">
                                <span aria-hidden="true">&lt;</span> Previous
                            </a>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('dashboard', $payrollRangeQuery + ['payroll_range' => $payrollRange, 'payroll_reference_date' => $payrollTodayDate]) }}">Today</a>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('dashboard', $payrollRangeQuery + ['payroll_range' => $payrollRange, 'payroll_reference_date' => $payrollNextDate]) }}">
                                Next <span aria-hidden="true">&gt;</span>
                            </a>
                        </nav>
                    </div>
                </div>
                <div class="chart-wrap"><canvas id="payrollChart" aria-label="Net payroll for {{ $payrollRangeLabel }}" role="img"></canvas></div>
            </section>
        </div>
        <div class="col-xl-5">
            <section class="panel">
                <h2>Recent leave requests</h2>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr><th scope="col">Employee</th><th scope="col">Dates</th><th scope="col">Status</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($recentLeaves as $leave)
                                <tr>
                                    <td>{{ $leave->name }}</td>
                                    <td>{{ $leave->start_date }} &ndash; {{ $leave->end_date }}</td>
                                    <td><span class="pill">{{ ucfirst($leave->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="small-muted">No leave requests yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        const attendance = @json($attendanceTrend);
        const departments = @json($departments);
        const payroll = @json($payrollTrend);
        const chartOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } }
        };

        new Chart(document.getElementById('attendanceChart'), {
            type: 'line',
            data: {
                labels: attendance.map(item => item.label),
                datasets: [{
                    data: attendance.map(item => item.value),
                    borderColor: '#655cf5',
                    backgroundColor: 'rgba(101, 92, 245, .12)',
                    fill: true,
                    tension: .35
                }]
            },
            options: chartOptions
        });

        new Chart(document.getElementById('departmentChart'), {
            type: 'doughnut',
            data: {
                labels: departments.map(item => item.label),
                datasets: [{
                    data: departments.map(item => item.value),
                    backgroundColor: ['#655cf5', '#16a6a0', '#f5b94d', '#ee789a', '#7f96bd', '#8c70c9']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            generateLabels(chart) {
                                const labels = Chart.overrides.doughnut.plugins.legend.labels.generateLabels(chart);
                                const values = chart.data.datasets[0].data;

                                return labels.map(label => ({
                                    ...label,
                                    text: `${chart.data.labels[label.index]} (${values[label.index] ?? 0})`
                                }));
                            }
                        }
                    }
                }
            }
        });

        new Chart(document.getElementById('payrollChart'), {
            type: 'bar',
            data: {
                labels: payroll.map(item => item.label),
                datasets: [{
                    data: payroll.map(item => item.value),
                    backgroundColor: '#16a6a0',
                    borderRadius: 7
                }]
            },
            options: chartOptions
        });
    </script>
@endsection
