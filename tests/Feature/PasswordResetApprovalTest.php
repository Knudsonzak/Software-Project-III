<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PasswordResetRequest as PasswordResetRequestModel;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sets_password_when_approving_request_without_sending_email(): void
    {
        $this->app['env'] = 'production';
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Notification::fake();

        $employee = $this->employee('employee@example.com');
        $admin = $this->employee('admin@example.com', 'admin');

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $employee->email])
            ->assertRedirect(route('password.request'));

        $resetRequest = PasswordResetRequestModel::where('emp_id', $employee->emp_id)->firstOrFail();
        $this->assertSame('pending', $resetRequest->status);

        $this->assertTrue(Hash::check('password123', $employee->fresh()->password));

        $this->actingAs($admin)
            ->get(route('admin.password-reset-requests.index'))
            ->assertOk()
            ->assertSee($employee->email);

        $this->post(route('admin.password-reset-requests.approve', $resetRequest->id), [
            'password' => 'new-password-123',
            'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password');
        $this->assertSame('pending', $resetRequest->fresh()->status);
        $this->assertTrue(Hash::check('password123', $employee->fresh()->password));

        $this->post(route('admin.password-reset-requests.approve', $resetRequest->id), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('password_reset_requests', [
            'id' => $resetRequest->id,
            'status' => 'approved',
            'reviewed_by' => $admin->emp_id,
        ]);
        $this->assertTrue(Hash::check('new-password-123', $employee->fresh()->password));

        Auth::logout();
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('An administrator has set your new password.');

        $this->assertNotNull($resetRequest->fresh()->completed_at);
        Notification::assertNothingSent();
    }

    public function test_only_admin_can_reject_reset_requests_and_unknown_email_is_not_recorded(): void
    {
        Notification::fake();

        $employee = $this->employee('employee@example.com');
        $resetRequest = PasswordResetRequestModel::create(['emp_id' => $employee->emp_id]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status');
        $this->assertSame(1, PasswordResetRequestModel::count());

        $this->actingAs($employee)
            ->get(route('admin.password-reset-requests.index'))
            ->assertForbidden();
        $this->actingAs($employee)
            ->post(route('admin.password-reset-requests.reject', $resetRequest->id))
            ->assertForbidden();

        $admin = $this->employee('admin@example.com', 'admin');
        $this->actingAs($admin)
            ->post(route('admin.password-reset-requests.reject', $resetRequest->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('password_reset_requests', [
            'id' => $resetRequest->id,
            'status' => 'rejected',
        ]);
        Notification::assertNothingSent();
    }

    private function employee(string $email, string $role = 'employee'): Employee
    {
        return Employee::create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'password' => 'password123',
            'salary' => 50000,
            'role' => $role,
        ]);
    }
}
