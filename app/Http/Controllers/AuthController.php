<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PasswordResetRequest as PasswordResetRequestModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function showPasswordReset(Request $request)
    {
        $resetRequest = PasswordResetRequestModel::with('employee')
            ->find($request->session()->get('password_reset_request_id'));

        if ($resetRequest && $resetRequest->status === 'rejected') {
            $request->session()->forget('password_reset_request_id');
            $resetRequest = null;
        }

        return view('forgot-password', compact('resetRequest'));
    }

    public function requestPasswordReset(Request $request)
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $employee = Employee::where('email', $validated['email'])->first();

        if ($employee) {
            $currentRequest = PasswordResetRequestModel::find($request->session()->get('password_reset_request_id'));

            if (! $currentRequest
                || $currentRequest->emp_id !== $employee->emp_id
                || $currentRequest->status === 'rejected'
                || $currentRequest->completed_at) {
                $currentRequest = PasswordResetRequestModel::create(['emp_id' => $employee->emp_id]);
            }

            $request->session()->put('password_reset_request_id', $currentRequest->id);
        }

        return back()->with('status', 'If an account exists for that email, a password reset request has been sent to an administrator.');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);

        $employee = Employee::where('email', $request->email)->first();
        if (! $employee || ! Hash::check($request->password, $employee->password)) {
            if (! $request->expectsJson()) {
                return back()->withErrors([
                    'email' => 'The email or password is incorrect.',
                ])->onlyInput('email');
            }

            return response()->json(['message' => 'Incorrect password or email'], 401);
        }

        if (! $request->expectsJson()) {
            Auth::guard('web')->login($employee);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        $token = $employee->createToken('api')->plainTextToken;

        return response()->json([
            'message' => 'Signed in.',
            'token' => $token,
            'user' => [
                'id' => $employee->emp_id,
                'name' => $employee->name,
                'email' => $employee->email,
                'created_at' => $employee->created_at,
            ],
        ], 200);
    }

    public function logout(Request $request)
    {
        $employee = Auth::guard('web')->user();

        if ($employee instanceof Employee) {
            PersonalAccessToken::where('tokenable_type', Employee::class)
                ->where('tokenable_id', $employee->emp_id)
                ->delete();
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
