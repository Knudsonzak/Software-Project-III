<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="stylesheet" href="{{ asset('css/login.css') }}">
</head>
<body class="reset-page">
    <div class="container">
        <div class="logo-section">
            <img class="logo" src="{{ asset('images/smarthr-gradient-group-logo.png') }}" alt="SmartHR">
            <h1>Reset Password</h1>
        </div>

        @if ($errors->any())
            <div class="error-message" role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email">
            </div>
            <div class="form-group">
                <label for="email_confirmation">Retype email</label>
                <input type="email" id="email_confirmation" name="email_confirmation" required autocomplete="off">
            </div>
            <div class="form-group">
                <label for="password">New password</label>
                <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="password_confirmation">Retype new password</label>
                <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password">
            </div>
            <button type="submit" class="sign-in-btn">Reset Password</button>
        </form>
        <div class="signup-section"><a href="{{ route('login') }}">Back to login</a></div>
    </div>
</body>
</html>
