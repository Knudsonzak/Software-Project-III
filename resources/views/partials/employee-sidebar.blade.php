@php
    $isAdmin = auth()->user()->role === 'admin';
    $isOwnProfile = ! $isAdmin && request()->routeIs('employees.show')
        && (int) request()->route('employee')->emp_id === (int) auth()->id();
    $isEmployeeDirectory = request()->is('employees*') && ! $isOwnProfile;
@endphp
<aside class="employee-sidebar sidebar">
    <a class="employee-brand" href="{{ route('dashboard') }}"><span class="employee-brand-mark" aria-hidden="true">✦</span> SmartHR</a>
    <div class="employee-identity">
        <img class="employee-avatar" src="{{ auth()->user()->profilePictureUrl() }}" alt="">
        <span><small>{{ $isAdmin ? 'Admin workspace' : 'Employee workspace' }}</small><strong>{{ auth()->user()->name }}</strong></span>
    </div>
    <nav class="employee-nav" aria-label="Employee navigation">
        <a class="employee-nav-item {{ request()->routeIs('dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><span aria-hidden="true">▦</span> Dashboard</a>
        <a class="employee-nav-item {{ request()->routeIs('timesheet') ? 'is-active' : '' }}" href="{{ route('timesheet') }}" @if (request()->routeIs('timesheet')) aria-current="page" @endif><span aria-hidden="true">◷</span> Timesheets</a>
        <a class="employee-nav-item {{ request()->is('leaves*') ? 'is-active' : '' }}" href="{{ route('leaves.index') }}" @if (request()->is('leaves*')) aria-current="page" @endif><span aria-hidden="true">◫</span> Leave requests</a>
        <a class="employee-nav-item {{ request()->routeIs('my-payslips.*') ? 'is-active' : '' }}" href="{{ route('my-payslips.index') }}" @if (request()->routeIs('my-payslips.*')) aria-current="page" @endif><span aria-hidden="true">▤</span> My Payslips</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="employee-nav-item employee-logout" type="submit"><span aria-hidden="true">↪</span> Log out</button>
        </form>
    </nav>
    <div class="employee-sidebar-footer">Your workspace, at a glance.</div>
</aside>
