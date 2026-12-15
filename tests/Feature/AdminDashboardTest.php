<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_navigation_keeps_role_links_and_active_page(): void
    {
        $admin = $this->createAdmin();
        foreach ([route('dashboard'), route('employees.index'), route('admin.attendance.index')] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()
                ->assertSee('Admin workspace')
                ->assertSee('class="employee-shell"', false)
                ->assertSee(route('employees.index'))
                ->assertSee(route('admin.attendance.index'))
                ->assertSee(route('admin.leaves.index'))
                ->assertSee(route('admin.password-reset-requests.index'))
                ->assertSee(route('logout'))
                ->assertSee('My profile')
                ->assertSee(route('employees.show', $admin))
                ->assertDontSee(route('timesheet'));
        }
        $directory = $this->get(route('employees.index'));
        $this->assertMatchesRegularExpression('/class="employee-nav-item is-active" href="'.preg_quote(route('employees.index'), '/').'"\s+aria-current="page"/', $directory->getContent());
    }

    public function test_employee_directory_remains_available(): void
    {
        $this->actingAs($this->createAdmin())->get('/employees')
            ->assertOk()
            ->assertSee('Employee directory');
    }

    public function test_dashboard_displays_current_workforce_and_payroll_data(): void
    {
        $admin = $this->createAdmin();
        $now = now();
        $departmentId = DB::table('departments')->insertGetId([
            'department_name' => 'Engineering',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'department_id');
        $employeeId = DB::table('employees')->insertGetId([
            'name' => 'Taylor Employee',
            'email' => 'taylor@example.com',
            'phone' => '555-0100',
            'password' => 'hashed-password',
            'salary' => 65000,
            'department_id' => $departmentId,
            'role' => 'employee',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'emp_id');
        DB::table('time_logs')->insert([
            'emp_id' => $employeeId,
            'clock_in' => $now->copy()->subHour(),
            'break_minutes' => 0,
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $leaveTypeId = DB::table('leave_types')->insertGetId([
            'name' => 'Annual',
            'default_days' => 15,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'leave_type_id');
        DB::table('leave_forms')->insert([
            'emp_id' => $employeeId,
            'start_date' => $now->toDateString(),
            'end_date' => $now->copy()->addDay()->toDateString(),
            'status' => 'pending',
            'reason' => 'Personal leave',
            'leave_type_id' => $leaveTypeId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('payrolls')->insert([
            'emp_id' => $employeeId,
            'base_salary' => 5000,
            'overtime_hours' => 0,
            'overtime_pay' => 0,
            'deductions' => 0,
            'net_salary' => 5000,
            'payment_status' => 'paid',
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Workforce Dashboard')
            ->assertSee('Total employees')
            ->assertSee('Present today')
            ->assertSee('Absent today')
            ->assertDontSee('Pending leave')
            ->assertDontSee('Net payroll this month')
            ->assertSee('Net payroll entries')
            ->assertViewHas('payrollTrend', fn ($trend) => $trend->sum('value') === 5000.0)
            ->assertSee('Engineering')
            ->assertSee('Taylor Employee');
    }

    public function test_attendance_chart_can_navigate_calendar_ranges(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $admin = $this->createAdmin();
        $alice = $this->createEmployee('alice@example.com');
        $bob = $this->createEmployee('bob@example.com');
        $outsideEmployee = $this->createEmployee('outside@example.com');

        foreach ([
            [$alice, '2026-12-07 08:00:00'],
            [$bob, '2026-12-13 08:00:00'],
            [$outsideEmployee, '2026-12-14 08:00:00'],
        ] as [$employee, $clockIn]) {
            DB::table('time_logs')->insert([
                'emp_id' => $employee->emp_id,
                'clock_in' => $clockIn,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('dashboard', ['range' => 'week', 'reference_date' => '2026-12-10']))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'Dec 7 – Dec 13, 2026')
            ->assertViewHas('attendanceTrend', function ($trend): bool {
                return $trend->count() === 7
                    && $trend->first()['value'] === 1
                    && $trend->last()['value'] === 1;
            })
            ->assertSee(route('dashboard', ['range' => 'week', 'reference_date' => '2026-11-30']));

        $this->actingAs($admin)
            ->get(route('dashboard', ['range' => 'day', 'reference_date' => '2026-12-07']))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'December 7, 2026')
            ->assertViewHas('attendanceTrend', fn ($trend) => $trend->count() === 1);

        $this->actingAs($admin)
            ->get(route('dashboard', ['range' => 'month', 'reference_date' => '2026-12-10']))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'December 2026')
            ->assertViewHas('attendanceTrend', fn ($trend) => $trend->count() === 31)
            ->assertSee(route('dashboard', ['range' => 'month', 'reference_date' => '2026-12-10']));

        $this->actingAs($admin)
            ->get(route('dashboard', ['range' => 'year', 'reference_date' => '2026-06-15']))
            ->assertOk()
            ->assertViewHas('rangeLabel', '2026')
            ->assertViewHas('attendanceTrend', fn ($trend) => $trend->count() === 12);

        Carbon::setTestNow();
    }

    public function test_payroll_chart_can_navigate_calendar_ranges_independently(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $admin = $this->createAdmin();

        foreach ([
            ['2026-12-07 10:00:00', 500, '2026-11-30'],
            ['2026-12-10 10:00:00', 700, '2026-12-07'],
            ['2026-12-14 10:00:00', 1000, '2026-12-14'],
        ] as [$paidAt, $netSalary, $weekStart]) {
            DB::table('payrolls')->insert([
                'emp_id' => $admin->emp_id,
                'week_start' => $weekStart,
                'base_salary' => $netSalary,
                'overtime_hours' => 0,
                'overtime_pay' => 0,
                'deductions' => 0,
                'net_salary' => $netSalary,
                'payment_status' => 'paid',
                'paid_at' => $paidAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin)
            ->get(route('dashboard', [
                'range' => 'day',
                'reference_date' => '2026-12-01',
                'payroll_range' => 'week',
                'payroll_reference_date' => '2026-12-10',
            ]))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'December 1, 2026')
            ->assertViewHas('payrollRangeLabel', 'Dec 7 – Dec 13, 2026')
            ->assertViewHas('payrollTrend', function ($trend): bool {
                return $trend->count() === 7
                    && $trend->first()['value'] === 500.0
                    && $trend->get(3)['value'] === 700.0
                    && $trend->last()['value'] === 0.0;
            })
            ->assertSee('payroll_reference_date=2026-11-30');

        Carbon::setTestNow();
    }

    public function test_employee_does_not_see_admin_dashboard_metrics(): void
    {
        $employee = Employee::create([
            'name' => 'Test Employee',
            'email' => 'employee@example.com',
            'password' => 'password123',
            'salary' => 50000,
            'role' => 'employee',
        ]);

        $this->actingAs($employee)->get('/dashboard')
            ->assertOk()
            ->assertSee('My leave requests')
            ->assertDontSee('Net payroll this month');
    }

    private function createAdmin(): Employee
    {
        return Employee::create([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'salary' => 50000,
            'role' => 'admin',
        ]);
    }

    private function createEmployee(string $email): Employee
    {
        return Employee::create([
            'name' => 'Test Employee',
            'email' => $email,
            'password' => 'password123',
            'salary' => 50000,
            'role' => 'employee',
        ]);
    }
}
