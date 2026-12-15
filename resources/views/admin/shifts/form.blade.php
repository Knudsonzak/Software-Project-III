<section class="panel shift-form-panel" aria-labelledby="shift-form-title">
    <div class="shift-form-heading">
        <div>
            <h2 id="shift-form-title">{{ $editing ? 'Shift details' : 'New shift' }}</h2>
            <p>Set up the details, select employees, and choose their working days.</p>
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

        <div class="shift-details-fields">
            <div class="shift-name-field">
                <label class="form-label" for="name">Shift name</label>
                <input class="form-control" id="name" name="name" type="text" maxlength="100" value="{{ old('name', $shift->name) }}" placeholder="e.g. First shift" required>
                <p class="shift-field-hint">Choose a name that makes this schedule easy to recognize.</p>
            </div>
                <fieldset class="shift-employee-fieldset">
                    <legend>Assign employees</legend>
                    <p>Select at least one employee who follows this schedule.</p>
                    @php
                        $selectedEmployeeValues = array_map('strval', (array) old('employee_ids', session()->hasOldInput() ? [] : $selectedEmployeeIds));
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

        <details class="shift-effective-dates" @if (old('effective_from', $shift->effective_from) || old('effective_until', $shift->effective_until) || $errors->has('effective_from') || $errors->has('effective_until')) open @endif>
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
            <span class="shift-time-format">15-minute intervals &middot; hh:mm AM/PM</span>
        </div>

        <div class="shift-week-tools" hidden data-week-tools>
            <button type="button" class="button button-outline shift-tool-button" data-add-weekdays>Add Monday–Friday</button>
            <span>Choose a day’s times, then copy them to other enabled days with empty times.</span>
        </div>
        <p class="shift-tool-feedback" data-copy-feedback aria-live="polite"></p>

        <div class="shift-week-grid">
            @foreach ($weekdays as $dayNumber => $dayName)
                @php
                    $savedDay = $days->get($dayNumber);
                    $enabled = (bool) old("days.{$dayNumber}.enabled", session()->hasOldInput() ? false : $savedDay !== null);
                    $startValue = old("days.{$dayNumber}.start", ! session()->hasOldInput() && $savedDay ? \Carbon\Carbon::parse($savedDay->expected_start)->format('h:i A') : '');
                    $endValue = old("days.{$dayNumber}.end", ! session()->hasOldInput() && $savedDay ? \Carbon\Carbon::parse($savedDay->expected_end)->format('h:i A') : '');
                @endphp
                <fieldset class="shift-day-card {{ $enabled ? '' : 'is-disabled' }}" data-shift-day data-day-number="{{ $dayNumber }}">
                    <legend>{{ $dayName }}</legend>
                    <label class="shift-day-toggle">
                        <input type="checkbox" name="days[{{ $dayNumber }}][enabled]" value="1" data-day-toggle @checked($enabled)>
                        <span>Schedule this day</span>
                    </label>
                    <div class="shift-time-fields">
                        <label>
                            <span>Start</span>
                            <select
                                class="form-select"
                                name="days[{{ $dayNumber }}][start]"
                                data-time-input
                                data-start-time
                                required
                                @disabled(! $enabled)
                            >
                                <option value="" disabled @selected($startValue === '')>Select start time</option>
                                @foreach ($timeOptions as $timeOption)
                                    <option value="{{ $timeOption }}" @selected($startValue === $timeOption)>{{ $timeOption }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            <span>End</span>
                            <select
                                class="form-select"
                                name="days[{{ $dayNumber }}][end]"
                                data-time-input
                                data-end-time
                                required
                                @disabled(! $enabled)
                            >
                                <option value="" disabled @selected($endValue === '')>Select end time</option>
                                @foreach ($timeOptions as $timeOption)
                                    <option value="{{ $timeOption }}" @selected($endValue === $timeOption)>{{ $timeOption }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <button type="button" class="shift-copy-button" data-copy-times hidden>Copy times to empty enabled days</button>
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
        const dayCards = Array.from(document.querySelectorAll('[data-shift-day]'));
        const copyFeedback = document.querySelector('[data-copy-feedback]');
        document.querySelector('[data-week-tools]').hidden = false;

        dayCards.forEach((dayCard) => {
            const toggle = dayCard.querySelector('[data-day-toggle]');
            const inputs = dayCard.querySelectorAll('[data-time-input]');
            const start = dayCard.querySelector('[data-start-time]');
            const end = dayCard.querySelector('[data-end-time]');
            const feedback = dayCard.querySelector('[data-day-feedback]');
            const copyButton = dayCard.querySelector('[data-copy-times]');
            copyButton.hidden = false;

            const updateDayState = () => {
                dayCard.classList.toggle('is-disabled', !toggle.checked);
                inputs.forEach((input) => {
                    input.disabled = !toggle.checked;
                    input.setCustomValidity('');
                });
                feedback.textContent = '';
                feedback.classList.remove('is-overnight', 'is-invalid');
                copyButton.disabled = !toggle.checked || !start.value || !end.value || start.value === end.value;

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
                updateDayState();
            });

            inputs.forEach((input) => input.addEventListener('change', updateDayState));

            copyButton.addEventListener('click', () => {
                let copied = 0;
                dayCards.forEach((target) => {
                    if (target === dayCard || !target.querySelector('[data-day-toggle]').checked) return;
                    const targetStart = target.querySelector('[data-start-time]');
                    const targetEnd = target.querySelector('[data-end-time]');
                    if (targetStart.value || targetEnd.value) return;
                    targetStart.value = start.value;
                    targetEnd.value = end.value;
                    targetStart.dispatchEvent(new Event('change'));
                    copied++;
                });
                copyFeedback.textContent = copied
                    ? `Copied times to ${copied} ${copied === 1 ? 'day' : 'days'}. Existing times were not changed.`
                    : 'No enabled days with empty times to fill.';
            });

            updateDayState();
        });

        document.querySelector('[data-add-weekdays]').addEventListener('click', () => {
            dayCards.forEach((dayCard) => {
                const toggle = dayCard.querySelector('[data-day-toggle]');
                if (Number(dayCard.dataset.dayNumber) <= 5 && !toggle.checked) {
                    toggle.checked = true;
                    toggle.dispatchEvent(new Event('change'));
                }
            });
        });
    </script>
@endsection
