<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function showPasswordReset()
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        return view('forgot-password');
    }

    public function resetPassword(Request $request)
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', 'confirmed'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $employee = Employee::where('email', $data['email'])->first();
        if (! $employee) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'No account was found for that email address.']);
        }

        $employee->update(['password' => Hash::make($data['password'])]);

        return redirect()->route('login')->with('status', 'Your password has been updated. You can now sign in.');
    }

    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
        ]);

        $employee = Employee::where('email', $request->email)->first();
        if (!$employee || !Hash::check($request->password, $employee->password)) {
            if (!$request->expectsJson()) {
                return back()->withErrors([
                    'email' => 'The email or password is incorrect.',
                ])->onlyInput('email');
            }

            return response()->json(['message' => 'Incorrect password or email'], 401);
        }

        if (!$request->expectsJson()) {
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
