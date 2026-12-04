<section class="panel" aria-labelledby="shift-form-title">
    <h2 id="shift-form-title">{{ $editing ? 'Shift details' : 'New shift details' }}</h2>

    @if ($errors->any())
        <div class="notice notice-error" role="alert">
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
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="emp_id">Employee</label>
                <select class="form-select" id="emp_id" name="emp_id" required>
                    <option value="">Select an employee</option>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->emp_id }}" @selected((string) old('emp_id', $shift->emp_id) === (string) $employee->emp_id)>
                            {{ $employee->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="work_date">Work date</label>
                <input class="form-control" id="work_date" name="work_date" type="date" value="{{ old('work_date', $shift->work_date?->format('Y-m-d')) }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="expected_start">Expected start</label>
                <input class="form-control" id="expected_start" name="expected_start" type="time" value="{{ old('expected_start', $shift->expected_start ? substr($shift->expected_start, 0, 5) : '') }}" required>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="expected_end">Expected end</label>
                <input class="form-control" id="expected_end" name="expected_end" type="time" value="{{ old('expected_end', $shift->expected_end ? substr($shift->expected_end, 0, 5) : '') }}" required>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-4">
            <button class="button button-primary" type="submit">{{ $editing ? 'Save changes' : 'Assign shift' }}</button>
            <a class="button button-outline" href="{{ route('admin.shifts.index') }}">Cancel</a>
        </div>
    </form>
</section>
