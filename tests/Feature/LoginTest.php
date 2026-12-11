<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_email_confirmation_resets_employee_and_admin_passwords(): void
    {
        foreach (['employee', 'admin'] as $role) {
            $employee = Employee::create([
                'name' => 'Test User',
                'email' => $role.'@example.com',
                'password' => 'password123',
                'salary' => 50000,
                'role' => $role,
            ]);
            $this->get(route('login'))->assertSee(route('password.request'));
            $this->get(route('password.request'))->assertOk()->assertSee('Retype email');
            $this->post(route('password.update'), [
                'email' => $employee->email,
                'email_confirmation' => $employee->email,
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertRedirect(route('login'))->assertSessionHas('status');
            $this->assertTrue(Hash::check('new-password-123', $employee->fresh()->password));
            $this->assertNotSame('new-password-123', $employee->fresh()->password);
            $this->post(route('signin'), [
                'email' => $employee->email,
                'password' => 'new-password-123',
            ])->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($employee);
            $this->post(route('logout'));
        }
    }

    public function test_reset_rejects_mismatches_unknown_email_and_short_password(): void
    {
        $employee = $this->createEmployee();
        $valid = [
            'email' => $employee->email,
            'email_confirmation' => $employee->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ];
        foreach ([
            [['email_confirmation' => 'different@example.com'], 'email'],
            [['email' => 'unknown@example.com', 'email_confirmation' => 'unknown@example.com'], 'email'],
            [['password_confirmation' => 'different'], 'password'],
            [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
        ] as [$changes, $field]) {
            $this->post(route('password.update'), array_replace($valid, $changes))->assertSessionHasErrors($field);
        }
        $this->assertTrue(Hash::check('password123', $employee->fresh()->password));
    }

    public function test_email_only_reset_is_unavailable_outside_local_or_testing(): void
    {
        $employee = $this->createEmployee();
        $this->app['env'] = 'production';
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->get(route('login'))->assertDontSee(route('password.request'));
        $this->get(route('password.request'))->assertNotFound();
        $this->post(route('password.update'), [
            'email' => $employee->email,
            'email_confirmation' => $employee->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertNotFound();
        $this->assertTrue(Hash::check('password123', $employee->fresh()->password));
    }

    public function test_login_form_submits_to_the_current_host(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('action="/login"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_employee_can_sign_in_and_be_reloaded_from_the_session(): void
    {
        $employee = $this->createEmployee();

        $this->post(route('signin'), [
            'email' => $employee->email,
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));

        Auth::forgetGuards();
        $this->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($employee, 'web');
    }

    public function test_user_table_credentials_do_not_authenticate_an_employee(): void
    {
        $employee = $this->createEmployee();
        User::factory()->create([
            'email' => $employee->email,
            'password' => 'user-password',
        ]);

        $this->from(route('login'))->post(route('signin'), [
            'email' => $employee->email,
            'password' => 'user-password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_employee_can_log_out_from_the_sidebar(): void
    {
        $employee = $this->createEmployee();
        $employee->createToken('test-device');

        $dashboardResponse = $this->actingAs($employee, 'web')->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Log out')
            ->assertSee(route('logout'))
            ->assertHeader('Pragma', 'no-cache');

        $cacheControl = $dashboardResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);

        $this->withSession(['logout_test' => 'present'])
            ->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('logout_test');

        $this->assertGuest('web');
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $employee->emp_id,
        ]);
    }

    public function test_json_login_returns_an_employee_token(): void
    {
        $employee = $this->createEmployee();

        $this->postJson(route('signin'), [
            'email' => $employee->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.id', $employee->emp_id)
            ->assertJsonPath('user.email', $employee->email)
            ->assertJsonStructure(['token']);
    }

    private function createEmployee(): Employee
    {
        return Employee::create([
            'name' => 'Test Employee',
            'email' => 'employee@example.com',
            'password' => 'password123',
            'salary' => 50000,
            'role' => 'employee',
        ]);
    }
}
