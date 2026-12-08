@extends('layout')

@section('title', 'Shift Management')

@section('content')
    <div class="page-heading shift-page-heading">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Shift schedules</h1>
            <p class="page-description">Manage recurring weekly shifts for employees.</p>
        </div>
        <a class="button button-primary" href="{{ route('admin.shifts.create') }}">Create shift</a>
    </div>

    <section class="panel attendance-table-panel shift-list-panel" aria-labelledby="shift-list-title">
        <div class="attendance-section-heading">
            <div>
                <h2 id="shift-list-title">All shifts</h2>
                <p>Each enabled weekday repeats for the employee while the shift is active.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table attendance-table align-middle shift-list-table">
                <thead>
                    <tr>
                        <th scope="col">Shift</th>
                        <th scope="col">Employees</th>
                        <th scope="col">Weekly schedule</th>
                        <th scope="col">Active period</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shifts as $shift)
                        <tr>
                            <td class="shift-name-cell">{{ $shift->name }}</td>
                            <td>
                                <div class="shift-assigned-employees">
                                    @forelse ($shift->employees as $employee)
                                        <span class="shift-employee-chip">{{ $employee->name }}</span>
                                    @empty
                                        <span class="text-muted">No employees assigned</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                <div class="shift-week-summary">
                                    @forelse ($shift->days as $day)
                                        @php
                                            $dayName = $weekdays[$day->day_of_week] ?? 'Day '.$day->day_of_week;
                                            $start = \Carbon\Carbon::parse($day->expected_start);
                                            $end = \Carbon\Carbon::parse($day->expected_end);
                                            $overnight = $end->format('H:i') < $start->format('H:i');
                                        @endphp
                                        <span class="shift-summary-day">
                                            <strong>{{ $dayName }}</strong>
                                            {{ $start->format('h:i A') }}–{{ $end->format('h:i A') }}                                            @if ($overnight) <span class="shift-next-day-note">Ends next day</span>@endif
                                        </span>
                                    @empty
                                        <span class="text-muted">No weekdays scheduled</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                @if ($shift->effective_from || $shift->effective_until)
                                    {{ $shift->effective_from?->format('M j, Y') ?? 'Any date' }}
                                    <span class="text-muted">to</span>
                                    {{ $shift->effective_until?->format('M j, Y') ?? 'Ongoing' }}
                                @else
                                    Ongoing
                                @endif
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.shifts.edit', $shift) }}">Edit</a>
                                    <a class="btn btn-sm btn-outline-danger" href="{{ route('admin.shifts.confirm-delete', $shift) }}">Delete</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="attendance-empty-state">
                                <strong>No shifts yet</strong>
                                <p>Create a shift to add an employee’s weekly schedule.</p>
                                <a class="button button-primary" href="{{ route('admin.shifts.create') }}">Create shift</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($shifts->hasPages())
            <div class="attendance-pagination">{{ $shifts->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
@endsection
