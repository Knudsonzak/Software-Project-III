<?php

namespace App\Http\Controllers;

use App\Models\PasswordResetRequest as PasswordResetRequestModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminPasswordResetController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->role === 'admin', 403);

        return view('admin.password-reset-requests.index', [
            'resetRequests' => PasswordResetRequestModel::with('employee')
                ->where('status', 'pending')
                ->orderBy('created_at')
                ->get(),
        ]);
    }

    public function approve(Request $request, int $requestId): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $result = DB::transaction(function () use ($request, $requestId, $validated): string {
            $resetRequest = PasswordResetRequestModel::with('employee')
                ->whereKey($requestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($resetRequest->status !== 'pending') {
                return 'processed';
            }

            $resetRequest->employee->update([
                'password' => Hash::make($validated['password']),
            ]);
            $resetRequest->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->emp_id,
                'reviewed_at' => now(),
                'completed_at' => now(),
            ]);

            return 'approved';
        });

        if ($result === 'approved') {
            return back()->with('success', 'Request approved and the employee password has been updated. Give the new password to the employee directly.');
        }

        return back()->with('error', $result === 'processed'
            ? 'This request has already been reviewed.'
            : 'Unable to approve this password reset request.');
    }

    public function reject(Request $request, int $requestId): RedirectResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $updated = PasswordResetRequestModel::query()
            ->whereKey($requestId)
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->emp_id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

        return back()->with($updated ? 'success' : 'error', $updated
            ? 'Password reset request rejected.'
            : 'This request has already been reviewed.');
    }
}
