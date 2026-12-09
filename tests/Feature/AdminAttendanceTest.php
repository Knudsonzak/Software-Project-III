<?php

namespace Tests\Feature;

use App\Models\Employee;
use Database\Seeders\AttendanceDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_attendance_by_date_range_and_employee_and_see_total_hours(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');
        $bob = $this->employee('bob@example.com', 'employee', 'Bob Employee');

        $this->insertLog($alice, '2026-11-24 08:00:00', null, 15, null);
        $this->insertLog($alice, '2026-11-23 08:00:00', '2026-11-23 16:00:00', 30, 7.5);
        $this->insertLog($bob, '2026-11-24 09:00:00', '2026-11-24 17:00:00', 0, 8);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', [
                'start_date' => '2026-11-23',
                'end_date' => '2026-11-24',
                'employee_id' => $alice->emp_id,
            ]))
            ->assertOk()
            ->assertSee('Attendance Management')
            ->assertSee('Alice Employee')
            ->assertDontSee('bob@example.com')
            ->assertSee('Nov 23, 2026')
            ->assertSee('11.25')
            ->assertSee('In progress');

        Carbon::setTestNow();
    }

    public function test_admin_attendance_defaults_to_today_and_lists_all_employee_records(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');
        $bob = $this->employee('bob@example.com', 'employee', 'Bob Employee');
        $this->insertLog($alice, '2026-11-24 08:00:00', '2026-11-24 10:00:00', 0, 2);
        $this->insertLog($bob, '2026-11-24 09:00:00', '2026-11-24 11:00:00', 0, 2);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('value="2026-11-24"', false)
            ->assertSee('Alice Employee')
            ->assertSee('Bob Employee');

        Carbon::setTestNow();
    }

    public function test_admin_attendance_displays_late_and_on_time_badges(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');
        $bob = $this->employee('bob@example.com', 'employee', 'Bob Employee');
        $casey = $this->employee('casey@example.com', 'employee', 'Casey Employee');

        $lateLogId = $this->insertLog($alice, '2026-11-24 09:07:00', '2026-11-24 17:00:00', 0, 7.88);
        $onTimeLogId = $this->insertLog($bob, '2026-11-24 09:05:00', '2026-11-24 17:00:00', 0, 7.92);
        $wrongDayLogId = $this->insertLog($casey, '2026-11-24 09:05:00', '2026-11-24 17:00:00', 0, 7.92);
        DB::table('time_logs')->where('id', $lateLogId)->update([
            'attendance_status' => 'late',
            'minutes_late' => 7,
        ]);
        DB::table('time_logs')->where('id', $onTimeLogId)->update([
            'attendance_status' => 'on_time',
        ]);
        DB::table('time_logs')->where('id', $wrongDayLogId)->update([
            'attendance_status' => 'wrong_day',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Late')
            ->assertSee('7 min')
            ->assertSee('On Time')
            ->assertSee('Wrong day');

        Carbon::setTestNow();
    }

    public function test_admin_can_filter_and_sort_attendance_by_department(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $engineeringId = $this->department('Engineering');
        $accountingId = $this->department('Accounting');
        $engineeringEmployee = $this->employee('engineering@example.com', 'employee', 'Engineering Employee', $engineeringId);
        $accountingEmployee = $this->employee('accounting@example.com', 'employee', 'Accounting Employee', $accountingId);

        $this->insertLog($engineeringEmployee, '2026-11-24 08:00:00', '2026-11-24 16:00:00', 30, 7.5);
        $this->insertLog($accountingEmployee, '2026-11-24 09:00:00', '2026-11-24 17:00:00', 30, 7.5);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['department_id' => $engineeringId]))
            ->assertOk()
            ->assertSee('Engineering')
            ->assertSee('engineering@example.com')
            ->assertDontSee('accounting@example.com')
            ->assertSee('value="'.$engineeringId.'" selected', false);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['department_sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['accounting@example.com', 'engineering@example.com']);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['department_sort' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['engineering@example.com', 'accounting@example.com']);

        Carbon::setTestNow();
    }

    public function test_demo_seed_data_appears_on_attendance_page_and_can_be_reseeded(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');

        $this->seed(AttendanceDemoSeeder::class);
        $firstSeededLogCount = DB::table('time_logs')->count();
        $this->seed(AttendanceDemoSeeder::class);

        $this->assertSame($firstSeededLogCount, DB::table('time_logs')->count());

        $this->actingAs($admin)
            ->get(route('admin.attendance.index'))
            ->assertOk()
            ->assertSee('Avery Morgan (Demo)')
            ->assertSee('Cameron Lee (Demo)')
            ->assertSee('Riley Patel (Demo)')
            ->assertSee('In progress');

        Carbon::setTestNow();
    }

    public function test_regular_employee_is_denied_access_to_admin_attendance(): void
    {
        $employee = $this->employee('employee@example.com');

        $this->actingAs($employee)
            ->get(route('admin.attendance.index'))
            ->assertForbidden();
    }

    public function test_admin_dashboard_reports_present_and_absent_employee_counts(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $presentEmployee = $this->employee('present@example.com', 'employee', 'Present Employee');
        $this->employee('absent-one@example.com', 'employee', 'Absent One');
        $this->employee('absent-two@example.com', 'employee', 'Absent Two');
        $this->insertLog($presentEmployee, '2026-11-24 08:00:00', null, 0, null);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('employeeCount', 3)
            ->assertViewHas('present', 1)
            ->assertViewHas('absent', 2)
            ->assertSee('Present today')
            ->assertSee('Absent today');

        Carbon::setTestNow();
    }

    private function employee(string $email, string $role = 'employee', ?string $name = null, ?int $departmentId = null): Employee
    {
        return Employee::create([
            'name' => $name ?? ucfirst($role).' User',
            'email' => $email,
            'password' => 'password123',
            'salary' => 50000,
            'role' => $role,
            'department_id' => $departmentId,
        ]);
    }

    private function department(string $name): int
    {
        return DB::table('departments')->insertGetId([
            'department_name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'department_id');
    }

    private function insertLog(Employee $employee, string $clockIn, ?string $clockOut, int $breakMinutes, ?float $hours): int
    {
        return DB::table('time_logs')->insertGetId([
            'emp_id' => $employee->emp_id,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'break_minutes' => $breakMinutes,
            'hours' => $hours,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
