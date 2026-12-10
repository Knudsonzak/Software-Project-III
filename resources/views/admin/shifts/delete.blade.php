@extends('layout')

@section('title', 'Delete Shift')

@section('content')
    <div class="page-heading shift-page-heading">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Delete shift</h1>
            <p class="page-description">Review the schedule before removing it.</p>
        </div>
    </div>

    <section class="panel shift-delete-panel" aria-labelledby="delete-shift-title">
        <div class="shift-delete-warning">
            <h2 id="delete-shift-title">Delete “{{ $shift->name }}”?</h2>
            <p>This will permanently remove this shift, its weekly day entries, and all employee assignments.</p>
        </div>

        <dl class="shift-delete-details">
            <div>
                <dt>Assigned employees</dt>
                <dd>
                    @forelse ($shift->employees as $employee)
                        <span class="shift-delete-day">{{ $employee->name }}</span>
                    @empty
                        No employees assigned
                    @endforelse
                </dd>
            </div>
            <div>
                <dt>Weekly schedule</dt>
                <dd>
                    @forelse ($shift->days as $day)
                        @php
                            $dayName = $weekdays[$day->day_of_week] ?? 'Day '.$day->day_of_week;
                            $start = \Carbon\Carbon::parse($day->expected_start);
                            $end = \Carbon\Carbon::parse($day->expected_end);
                        @endphp
                        <span class="shift-delete-day">
                            {{ $dayName }}: {{ $start->format('h:i A') }}–{{ $end->format('h:i A') }}
                            @if ($end->format('H:i') < $start->format('H:i')) <strong>(ends next day)</strong>@endif
                        </span>
                    @empty
                        No weekdays scheduled
                    @endforelse
                </dd>
            </div>
        </dl>

        <div class="shift-form-actions">
            <form method="POST" action="{{ route('admin.shifts.destroy', $shift) }}">
                @csrf
                @method('DELETE')
                <button class="button button-danger" type="submit">Delete shift</button>
            </form>
            <a class="button button-outline" href="{{ route('admin.shifts.edit', $shift) }}">Keep shift</a>
        </div>
    </section>
@endsection
