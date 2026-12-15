@php
    $isAdmin = auth()->user()->role === 'admin';
    $isOwnProfile = request()->routeIs('employees.show')
        && (int) request()->route('employee')->emp_id === (int) auth()->id();
    $isEmployeeDirectory = request()->is('employees*') && ! $isOwnProfile;
@endphp
<aside class="employee-sidebar sidebar">
    <a class="employee-brand" href="{{ route('dashboard') }}" aria-label="SmartHR dashboard">
        <img class="employee-brand-logo" src="{{ asset('images/smarthr-gradient-group-logo.png') }}" alt="">
    </a>
    <div class="employee-identity">
        <img class="employee-avatar" src="{{ auth()->user()->profilePictureUrl() }}" alt="">
        <span><small>{{ $isAdmin ? 'Admin workspace' : 'Employee workspace' }}</small><strong>{{ auth()->user()->name }}</strong></span>
    </div>
    <nav class="employee-nav" aria-label="Employee navigation">
        <a class="employee-nav-item {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><span aria-hidden="true">▦</span> Dashboard</a>
        @if ($isAdmin)
            <a class="employee-nav-item {{ $isEmployeeDirectory ? 'is-active' : '' }}" href="{{ route('employees.index') }}" @if ($isEmployeeDirectory) aria-current="page" @endif><span aria-hidden="true">♙</span> Employees</a>
            <a class="employee-nav-item {{ $isOwnProfile ? 'is-active' : '' }}" href="{{ route('employees.show', auth()->user()) }}" @if ($isOwnProfile) aria-current="page" @endif><span aria-hidden="true">●</span> My profile</a>
            <a class="employee-nav-item {{ request()->is('admin/shifts*') ? 'is-active' : '' }}" href="{{ route('admin.shifts.index') }}" @if (request()->is('admin/shifts*')) aria-current="page" @endif><span aria-hidden="true">▣</span> Shift schedule</a>
            <a class="employee-nav-item {{ request()->is('admin/attendance*') ? 'is-active' : '' }}" href="{{ route('admin.attendance.index') }}" @if (request()->is('admin/attendance*')) aria-current="page" @endif><span aria-hidden="true">◷</span> Attendance</a>
            <a class="employee-nav-item {{ request()->routeIs('payrolls.*') ? 'is-active' : '' }}" href="{{ route('payrolls.index') }}" @if (request()->routeIs('payrolls.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> Payroll</a>
            <a class="employee-nav-item {{ request()->is('admin/leaves*') ? 'is-active' : '' }}" href="{{ route('admin.leaves.index') }}" @if (request()->is('admin/leaves*')) aria-current="page" @endif><span aria-hidden="true">◫</span> Leave requests</a>
            <a class="employee-nav-item {{ request()->is('admin/password-reset-requests*') ? 'is-active' : '' }}" href="{{ route('admin.password-reset-requests.index') }}" @if (request()->is('admin/password-reset-requests*')) aria-current="page" @endif><span aria-hidden="true">↻</span> Password resets</a>
        @else
            <a class="employee-nav-item {{ request()->routeIs('timesheet') ? 'is-active' : '' }}" href="{{ route('timesheet') }}" @if (request()->routeIs('timesheet')) aria-current="page" @endif><span aria-hidden="true">◷</span> Timesheets</a>
            <a class="employee-nav-item {{ request()->is('leaves*') ? 'is-active' : '' }}" href="{{ route('leaves.index') }}" @if (request()->is('leaves*')) aria-current="page" @endif><span aria-hidden="true">◫</span> Leave requests</a>
            <a class="employee-nav-item {{ request()->routeIs('my-payslips.*') ? 'is-active' : '' }}" href="{{ route('my-payslips.index') }}" @if (request()->routeIs('my-payslips.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> My Payslips</a>
            <a class="employee-nav-item {{ $isOwnProfile ? 'is-active' : '' }}" href="{{ route('employees.show', auth()->user()) }}" @if ($isOwnProfile) aria-current="page" @endif><span aria-hidden="true">●</span> My profile</a>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="employee-nav-item employee-logout" type="submit"><span aria-hidden="true">↪</span> Log out</button>
        </form>
    </nav>
    <div class="employee-sidebar-footer">Your workspace, at a glance.</div>
</aside>
