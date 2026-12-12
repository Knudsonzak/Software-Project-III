<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_navigation_is_consistent_across_dashboard_and_profile(): void
    {
        $employee = $this->employee('employee@example.com');
        $links = [
            route('dashboard'),
            route('employees.show', $employee),
            route('timesheet'),
            route('leaves.index'),
            route('logout'),
        ];

        foreach ([route('dashboard'), route('employees.show', $employee), route('timesheet'), route('leaves.index')] as $url) {
            $response = $this->actingAs($employee)->get($url)->assertOk()
                ->assertSee('Employee workspace')
                ->assertSee('class="employee-shell"', false)
                ->assertDontSee('href="'.route('employees.index').'"', false)
                ->assertDontSee(route('admin.attendance.index'));
            foreach ($links as $link) {
                $response->assertSee($link);
            }
        }

        $profile = $this->get(route('employees.show', $employee));
        $this->assertMatchesRegularExpression('/class="employee-nav-item is-active" href="'.preg_quote(route('employees.show', $employee), '/').'"\s+aria-current="page"/', $profile->getContent());
    }

    public function test_employee_cannot_access_the_directory_or_another_profile(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');

        $this->actingAs($employee)->get(route('employees.index'))->assertForbidden();
        $this->get(route('employees.show', $other))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
        $this->get(route('employees.show', $employee))->assertOk()->assertSee($employee->email);
    }

    public function test_dashboard_shows_only_the_signed_in_employees_data(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $type = DB::table('leave_types')->insertGetId([
            'name' => 'Vacation',
            'default_days' => 10,
        ], 'leave_type_id');

        DB::table('time_logs')->insert([
            ['emp_id' => $employee->emp_id, 'clock_in' => '2026-11-20 08:00:00', 'clock_out' => '2026-11-20 10:00:00', 'break_minutes' => 30],
            ['emp_id' => $other->emp_id, 'clock_in' => '2026-11-20 00:00:00', 'clock_out' => '2026-11-20 10:00:00', 'break_minutes' => 0],
        ]);
        DB::table('leave_forms')->insert([
            ['emp_id' => $employee->emp_id, 'leave_type_id' => $type, 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'status' => 'pending'],
            ['emp_id' => $other->emp_id, 'leave_type_id' => $type, 'start_date' => '2027-01-01', 'end_date' => '2027-01-02', 'status' => 'pending'],
        ]);
        DB::table('payrolls')->insert([
            ['emp_id' => $employee->emp_id, 'base_salary' => 1000, 'net_salary' => 1000, 'created_at' => now()],
            ['emp_id' => $other->emp_id, 'base_salary' => 9999, 'net_salary' => 9999, 'created_at' => now()],
        ]);

        $response = $this->actingAs($employee)->get(route('dashboard'));

        $response->assertOk()
            ->assertViewIs('employee-dashboard')
            ->assertViewHas('monthHours', 1.5)
            ->assertViewHas('pendingLeaves', 1)
            ->assertViewHas('weekly', fn ($weekly) => $weekly->last()['hours'] === 1.5)
            ->assertSee('$1,000.00')
            ->assertDontSee('$9,999.00')
            ->assertSee('Dec 1, 2026')
            ->assertDontSee('Jan 1, 2027');

        Carbon::setTestNow();
    }

    public function test_dashboard_shows_aggregate_department_counts_including_empty_departments(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('private.person@example.com');
        $engineeringId = DB::table('departments')->insertGetId([
            'department_name' => 'Engineering',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'department_id');
        $emptyDepartmentId = DB::table('departments')->insertGetId([
            'department_name' => 'Research',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'department_id');
        DB::table('employees')->where('emp_id', $employee->emp_id)->update(['department_id' => $engineeringId]);
        DB::table('employees')->where('emp_id', $other->emp_id)->update(['department_id' => $engineeringId]);

        $response = $this->actingAs($employee)->get(route('dashboard'));

        $response->assertOk()
            ->assertViewHas('departments', function ($departments) use ($engineeringId, $emptyDepartmentId) {
                return $departments->mapWithKeys(fn ($department) => [
                    $department->department_id => [
                        'name' => $department->department_name,
                        'count' => $department->employees_count,
                    ],
                ])->all() === [
                    $engineeringId => ['name' => 'Engineering', 'count' => 2],
                    $emptyDepartmentId => ['name' => 'Research', 'count' => 0],
                ];
            })
            ->assertSee('Engineering')
            ->assertSee('Engineering (2)')
            ->assertSee('Research (0)')
            ->assertSee('Research')
            ->assertDontSee('private.person@example.com', false);
    }

    public function test_employee_can_clock_in_and_out_and_dashboard_shows_a_live_timer(): void
    {
        Carbon::setTestNow('2026-11-20 08:00:00');
        $employee = $this->employee('employee@example.com');

        $this->actingAs($employee)
            ->post(route('clock-in'))
            ->assertRedirect(route('dashboard'));

        $timeLog = DB::table('time_logs')->where('emp_id', $employee->emp_id)->first();
        $this->assertNotNull($timeLog);
        $this->assertNull($timeLog->clock_out);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Clock out')
            ->assertSee('id="session-stopwatch"', false)
            ->assertSee('data-clock-in="2026-11-20T08:00:00', false)
            ->assertSee('setInterval(updateStopwatch, 1000)');

        Carbon::setTestNow('2026-11-20 10:30:00');

        $this->post(route('clock-out'))
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLog->id,
            'clock_out' => '2026-11-20 10:30:00',
            'hours' => 2.50,
        ]);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Clock in');

        Carbon::setTestNow();
    }

    public function test_employee_cannot_clock_in_twice_or_clock_out_without_an_open_time_log(): void
    {
        $employee = $this->employee('employee@example.com');

        $this->actingAs($employee)
            ->post(route('clock-out'))
            ->assertSessionHas('error', 'You are not currently clocked in.');

        $this->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->post(route('clock-in'))
            ->assertSessionHas('error', 'You are already clocked in.');

        $this->assertDatabaseCount('time_logs', 1);
    }

    public function test_admin_cannot_use_employee_clock_controls(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');

        $this->actingAs($admin)
            ->post(route('clock-in'))
            ->assertForbidden();

        $this->assertDatabaseCount('time_logs', 0);
    }

    private function employee(string $email, string $role = 'employee'): Employee
    {
        return Employee::create([
            'name' => 'Test Employee',
            'email' => $email,
            'password' => 'password123',
            'salary' => 50000,
            'role' => $role,
        ]);
    }
}
