<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">
</head>
<body class="reset-page">
    <div class="container">
        <div class="logo-section">
            <img class="logo" src="{{ asset('images/smarthr-gradient-group-logo.png') }}" alt="SmartHR">
            <h1>Forgot Password</h1>
        </div>

        @if (session('status'))
            <div class="success-message" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="error-message" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($resetRequest?->status === 'approved' && $resetRequest->completed_at)
            <p>An administrator has set your new password. Contact them to receive it.</p>
        @elseif ($resetRequest?->status === 'pending')
            <p>Your request is waiting for administrator approval. Refresh this page after it has been approved.</p>
        @else
            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email">
                </div>
                <button type="submit" class="sign-in-btn">Request Password Reset</button>
            </form>
        @endif
        <div class="signup-section"><a href="{{ route('login') }}">Back to login</a></div>
    </div>
</body>
</html>
