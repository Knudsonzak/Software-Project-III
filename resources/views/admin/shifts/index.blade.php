@extends('layout')

@section('title', 'Shift Management')

@section('content')
    <div class="page-heading d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Shift Management</h1>
            <p class="page-description">Assign and manage planned employee work shifts.</p>
        </div>
        <a class="button button-primary" href="{{ route('admin.shifts.create') }}">Assign shift</a>
    </div>

    <section class="panel attendance-table-panel" aria-labelledby="shift-schedule-title">
        <div class="attendance-section-heading">
            <div>
                <h2 id="shift-schedule-title">Admin Schedule</h2>
                <p>Planned employee shifts, ordered by date and start time.</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table attendance-table align-middle">
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Work date</th>
                        <th scope="col">Expected start</th>
                        <th scope="col">Expected end</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shifts as $shift)
                        <tr>
                            <td>{{ $shift->employee->name }}</td>
                            <td>{{ $shift->work_date->format('M j, Y') }}</td>
                            <td>{{ \Carbon\Carbon::parse($shift->expected_start)->format('g:i A') }}</td>
                            <td>{{ \Carbon\Carbon::parse($shift->expected_end)->format('g:i A') }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-2">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.shifts.edit', $shift) }}">Edit</a>
                                    <form method="POST" action="{{ route('admin.shifts.destroy', $shift) }}" onsubmit="return confirm('Delete this shift?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="attendance-empty-state">No shifts have been assigned yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($shifts->hasPages())
            <div class="attendance-pagination">{{ $shifts->links('pagination::bootstrap-5') }}</div>
        @endif
    </section>
@endsection
