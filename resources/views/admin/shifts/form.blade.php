<section class="panel shift-form-panel" aria-labelledby="shift-form-title">
    <div class="shift-form-heading">
        <div>
            <h2 id="shift-form-title">{{ $editing ? 'Shift details' : 'New shift' }}</h2>
            <p>Name the schedule, choose its employees, then enable the weekdays they work.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="notice notice-error" role="alert">
            <strong>We couldn’t save this shift.</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.shifts.update', $shift) : route('admin.shifts.store') }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="row g-3 shift-details-fields">
            <div class="col-lg-5">
                <label class="form-label" for="name">Shift name</label>
                <input class="form-control" id="name" name="name" type="text" maxlength="100" value="{{ old('name', $shift->name) }}" placeholder="e.g. First shift" required>
            </div>
            <div class="col-12">
                <fieldset class="shift-employee-fieldset">
                    <legend>Assign employees</legend>
                    <p>Select everyone who follows this weekly schedule.</p>
                    @php
                        $selectedEmployeeValues = array_map('strval', (array) old('employee_ids', $selectedEmployeeIds));
                    @endphp
                    <div class="shift-employee-grid">
                        @forelse ($employees as $employee)
                            <label class="shift-employee-option">
                                <input
                                    type="checkbox"
                                    name="employee_ids[]"
                                    value="{{ $employee->emp_id }}"
                                    @checked(in_array((string) $employee->emp_id, $selectedEmployeeValues, true))
                                >
                                <span>{{ $employee->name }}</span>
                            </label>
                        @empty
                            <p class="shift-no-employees">No employee accounts are available to assign.</p>
                        @endforelse
                    </div>
                </fieldset>
            </div>
        </div>

        <details class="shift-effective-dates">
            <summary>Optional schedule dates</summary>
            <p>Leave these blank for a schedule that remains active indefinitely.</p>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="effective_from">Starts on</label>
                    <input class="form-control" id="effective_from" name="effective_from" type="date" value="{{ old('effective_from', $shift->effective_from?->format('Y-m-d')) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="effective_until">Ends on</label>
                    <input class="form-control" id="effective_until" name="effective_until" type="date" value="{{ old('effective_until', $shift->effective_until?->format('Y-m-d')) }}">
                </div>
            </div>
        </details>

        <div class="shift-week-heading">
            <div>
                <h3>Weekly schedule</h3>
                <p>Times use your local time. If the end time is earlier than the start, the shift ends the next day.</p>
            </div>
            <span class="shift-time-format">hh:mm AM/PM</span>
        </div>

        <div class="shift-week-grid">
            @foreach ($weekdays as $dayNumber => $dayName)
                @php
                    $savedDay = $days->get($dayNumber);
                    $enabled = (bool) old("days.{$dayNumber}.enabled", $savedDay !== null);
                    $startValue = old("days.{$dayNumber}.start", $savedDay ? \Carbon\Carbon::parse($savedDay->expected_start)->format('h:i A') : '');
                    $endValue = old("days.{$dayNumber}.end", $savedDay ? \Carbon\Carbon::parse($savedDay->expected_end)->format('h:i A') : '');
                @endphp
                <fieldset class="shift-day-card {{ $enabled ? '' : 'is-disabled' }}" data-shift-day>
                    <legend>{{ $dayName }}</legend>
                    <label class="shift-day-toggle">
                        <input type="checkbox" name="days[{{ $dayNumber }}][enabled]" value="1" data-day-toggle @checked($enabled)>
                        <span>Schedule this day</span>
                    </label>
                    <div class="shift-time-fields">
                        <label>
                            <span>Start</span>
                            <input
                                class="form-control"
                                type="text"
                                name="days[{{ $dayNumber }}][start]"
                                value="{{ $startValue }}"
                                placeholder="hh:mm AM"
                                maxlength="8"
                                inputmode="text"
                                autocomplete="off"
                                pattern="(?:0[1-9]|1[0-2]):[0-5][0-9] (?:AM|PM|am|pm)"
                                title="Enter a time such as 09:00 AM"
                                data-time-input
                                data-start-time
                                @disabled(! $enabled)
                            >
                        </label>
                        <label>
                            <span>End</span>
                            <input
                                class="form-control"
                                type="text"
                                name="days[{{ $dayNumber }}][end]"
                                value="{{ $endValue }}"
                                placeholder="hh:mm PM"
                                maxlength="8"
                                inputmode="text"
                                autocomplete="off"
                                pattern="(?:0[1-9]|1[0-2]):[0-5][0-9] (?:AM|PM|am|pm)"
                                title="Enter a time such as 05:00 PM"
                                data-time-input
                                data-end-time
                                @disabled(! $enabled)
                            >
                        </label>
                    </div>
                    <p class="shift-day-feedback" data-day-feedback aria-live="polite"></p>
                </fieldset>
            @endforeach
        </div>

        <div class="shift-form-actions">
            <button class="button button-primary" type="submit">{{ $editing ? 'Save changes' : 'Create shift' }}</button>
            <a class="button button-outline" href="{{ route('admin.shifts.index') }}">Cancel</a>
            @if ($editing)
                <a class="button button-danger shift-delete-button" href="{{ route('admin.shifts.confirm-delete', $shift) }}">Delete shift</a>
            @endif
        </div>
    </form>
</section>

@section('scripts')
    <script>
        document.querySelectorAll('[data-shift-day]').forEach((dayCard) => {
            const toggle = dayCard.querySelector('[data-day-toggle]');
            const inputs = dayCard.querySelectorAll('[data-time-input]');
            const start = dayCard.querySelector('[data-start-time]');
            const end = dayCard.querySelector('[data-end-time]');
            const feedback = dayCard.querySelector('[data-day-feedback]');

            const normalizeTime = (input) => {
                const match = input.value.trim().match(/^(\d{1,2}):([0-5]\d)\s*(AM|PM)$/i);

                if (match) {
                    input.value = `${match[1].padStart(2, '0')}:${match[2]} ${match[3].toUpperCase()}`;
                }
            };

            const updateDayState = () => {
                dayCard.classList.toggle('is-disabled', !toggle.checked);
                inputs.forEach((input) => {
                    input.disabled = !toggle.checked;
                    input.setCustomValidity('');
                });
                feedback.textContent = '';
                feedback.classList.remove('is-overnight', 'is-invalid');

                if (!toggle.checked || !start.value || !end.value) {
                    return;
                }

                const toMinutes = (value) => {
                    const match = value.match(/^(\d{2}):(\d{2})\s*(AM|PM)$/i);
                    if (!match) return null;

                    let hours = Number(match[1]) % 12;
                    if (match[3].toUpperCase() === 'PM') hours += 12;

                    return hours * 60 + Number(match[2]);
                };
                const startMinutes = toMinutes(start.value);
                const endMinutes = toMinutes(end.value);

                if (startMinutes === null || endMinutes === null) {
                    return;
                }

                if (startMinutes === endMinutes) {
                    end.setCustomValidity('End time must be different from start time.');
                    feedback.textContent = 'End time must be different from start time.';
                    feedback.classList.add('is-invalid');
                } else if (endMinutes < startMinutes) {
                    feedback.textContent = 'Ends next day';
                    feedback.classList.add('is-overnight');
                }
            };

            toggle.addEventListener('change', () => {
                if (!toggle.checked) {
                    inputs.forEach((input) => {
                        input.value = '';
                    });
                }
                updateDayState();
            });

            inputs.forEach((input) => {
                input.addEventListener('blur', () => {
                    normalizeTime(input);
                    updateDayState();
                });
                input.addEventListener('input', updateDayState);
            });

            updateDayState();
        });
    </script>
@endsection
