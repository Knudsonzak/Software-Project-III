@extends('layout')

@section('title', 'Password Reset Requests')

@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">Administration</p>
            <h1>Password Reset Requests</h1>
            <p class="page-description">Set a new password for the employee when approving their request.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="notice notice-error" role="alert">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="card password-reset-requests-card" aria-label="Pending password reset requests">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Employee</th>
                        <th scope="col">Email</th>
                        <th scope="col">Requested</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($resetRequests as $resetRequest)
                        <tr>
                            <td>{{ $resetRequest->employee->name }}</td>
                            <td>{{ $resetRequest->employee->email }}</td>
                            <td>{{ $resetRequest->created_at->setTimezone(config('app.display_timezone'))->format('M j, Y g:i A') }}</td>
                            <td>
                                <div class="password-reset-actions">
                                    <form method="POST" action="{{ route('admin.password-reset-requests.approve', $resetRequest->id) }}">
                                        @csrf
                                        <label for="password-{{ $resetRequest->id }}">New password</label>
                                        <input id="password-{{ $resetRequest->id }}" type="password" name="password" minlength="8" required autocomplete="new-password">
                                        <label for="password-confirmation-{{ $resetRequest->id }}">Confirm password</label>
                                        <input id="password-confirmation-{{ $resetRequest->id }}" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password">
                                        <button class="button button-primary" type="submit">Set Password &amp; Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.password-reset-requests.reject', $resetRequest->id) }}">
                                        @csrf
                                        <button class="button button-danger" type="submit">Reject</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty-state">No pending password reset requests.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
