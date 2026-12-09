@extends('layout')

@section('title', 'Employee details')

@section('content')
    <a class="back-link" href="{{ auth()->user()->role === 'admin' ? route('employees.index') : route('dashboard') }}"><span aria-hidden="true">&larr;</span> {{ auth()->user()->role === 'admin' ? 'All employees' : 'Dashboard' }}</a>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Employee profile</p>
            <h1>Employee details</h1>
            <p class="page-description">View account and employment information.</p>
        </div>
        @if (auth()->user()->role === 'admin')
            <a class="button button-primary" href="{{ url('/employees/' . $employee->emp_id . '/edit') }}">Edit employee</a>
        @endif
    </div>

    <section class="card profile-card" aria-labelledby="employee-name">
        <div class="profile-header">
            <img class="avatar avatar-large" src="{{ $employee->profilePictureUrl() }}" alt="">
            <div>
                <h2 id="employee-name">{{ $employee->name }}</h2>
                <p>{{ $employee->email }}</p>
                <span class="badge">{{ ucfirst($employee->role) }}</span>
            </div>
        </div>

        <div class="details-section">
            <div class="section-title">
                <h3>Account information</h3>
                <p>Personal and contact details for this employee.</p>
            </div>
            <dl class="details-grid">
                <div><dt>Employee ID</dt><dd>{{ $employee->emp_id }}</dd></div>
                <div><dt>Full name</dt><dd>{{ $employee->name }}</dd></div>
                <div><dt>Email address</dt><dd>{{ $employee->email }}</dd></div>
                <div><dt>Phone number</dt><dd>{{ $employee->phone ?: 'Not provided' }}</dd></div>
                <div><dt>Role</dt><dd>{{ ucfirst($employee->role) }}</dd></div>
            </dl>
        </div>

        <div class="details-section">
            <div class="section-title">
                <h3>Employment information</h3>
                <p>Details associated with this employee's position.</p>
            </div>
            <dl class="details-grid">
                <div><dt>Department</dt><dd>{{ $employee->department?->department_name ?? ($employee->department_id ? 'Department #' . $employee->department_id : 'Not assigned') }}</dd></div>
                <div><dt>Designation</dt><dd>{{ $employee->designation?->designation_name ?? ($employee->designation_id ? 'Designation #' . $employee->designation_id : 'Not assigned') }}</dd></div>
                <div><dt>Salary</dt><dd>{{ number_format((float) $employee->salary, 2) }}</dd></div>
            </dl>
        </div>
    </section>

    @if (auth()->user()->role === 'employee' && auth()->user()->emp_id === $employee->emp_id)
        <section class="card profile-picture-section" aria-labelledby="picture-title">
            <h2 id="picture-title">Update profile picture</h2>
            <p>JPEG, PNG or WebP, up to 2 MB.</p>
            <form method="POST" action="{{ route('profile.picture.update') }}" enctype="multipart/form-data">
                @csrf
                <div class="profile-picture-drop" id="profile-picture-drop">
                    <label for="profile_picture">Drag and drop an image here, or choose a file</label>
                    <input id="profile_picture" name="profile_picture" type="file" accept="image/jpeg,image/png,image/webp" required aria-describedby="picture-hint @error('profile_picture') profile-picture-error @enderror">
                    <span id="picture-hint" aria-live="polite">No file selected.</span>
                </div>
                @error('profile_picture') <span class="field-error" id="profile-picture-error" role="alert">{{ $message }}</span> @enderror
                <button class="button button-primary" type="submit">Save picture</button>
            </form>
        </section>
    @endif

    @if (auth()->user()->role === 'admin')
    <section class="danger-zone" aria-labelledby="danger-title">
        <div>
            <h2 id="danger-title">Delete employee</h2>
            <p>Permanently remove this employee account. This action cannot be undone.</p>
        </div>
        <form action="{{ url('/employees/' . $employee->emp_id) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this employee account? This action cannot be undone.');">
            @csrf
            @method('DELETE')
            <button class="button button-danger" type="submit">Delete employee</button>
        </form>
    </section>
    @endif
@endsection

@section('scripts')
    @if (auth()->user()->role === 'employee' && auth()->user()->emp_id === $employee->emp_id)
        <script>
            const dropZone = document.getElementById('profile-picture-drop');
            const pictureInput = document.getElementById('profile_picture');
            const pictureHint = document.getElementById('picture-hint');
            const updatePictureHint = () => {
                pictureHint.textContent = pictureInput.files.length ? pictureInput.files[0].name : 'No file selected.';
            };
            pictureInput.addEventListener('change', updatePictureHint);
            ['dragenter', 'dragover'].forEach(eventName => dropZone.addEventListener(eventName, event => {
                event.preventDefault();
                dropZone.classList.add('is-dragging');
            }));
            ['dragleave', 'drop'].forEach(eventName => dropZone.addEventListener(eventName, event => {
                event.preventDefault();
                dropZone.classList.remove('is-dragging');
            }));
            dropZone.addEventListener('drop', event => {
                if (event.dataTransfer.files.length !== 1) {
                    pictureInput.value = '';
                    pictureHint.textContent = 'Please drop one image.';
                    return;
                }
                pictureInput.files = event.dataTransfer.files;
                updatePictureHint();
            });
        </script>
    @endif
@endsection