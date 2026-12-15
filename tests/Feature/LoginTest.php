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

    public function test_production_login_shows_password_request_link_without_changing_password(): void
    {
        $employee = $this->createEmployee();
        $this->app['env'] = 'production';
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->get(route('login'))->assertSee(route('password.request'));
        $this->get(route('password.request'))->assertOk()->assertSee('Request Password Reset');
        $this->from(route('password.request'))->post(route('password.email'), [
            'email' => $employee->email,
        ])->assertRedirect(route('password.request'))->assertSessionHas('status');

        $this->assertDatabaseHas('password_reset_requests', [
            'emp_id' => $employee->emp_id,
            'status' => 'pending',
        ]);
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
