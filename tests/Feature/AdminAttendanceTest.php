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

    public function test_admin_can_filter_attendance_by_each_calendar_period(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');

        foreach ([
            '2025-12-31 23:59:59',
            '2026-01-01 00:00:00',
            '2026-12-01 00:00:00',
            '2026-12-07 00:00:00',
            '2026-12-10 08:00:00',
            '2026-12-10 23:59:59',
            '2026-12-13 23:59:59',
            '2026-12-14 00:00:00',
            '2026-12-31 23:59:59',
            '2027-01-01 00:00:00',
        ] as $clockIn) {
            $this->insertLog($alice, $clockIn, null, 0, null);
        }

        foreach ([
            'day' => ['December 10, 2026', 2],
            'week' => ['Dec 7 – Dec 13, 2026', 4],
            'month' => ['December 2026', 7],
            'year' => ['2026', 8],
        ] as $range => [$label, $matchingLogs]) {
            $this->actingAs($admin)
                ->get(route('admin.attendance.index', [
                    'range' => $range,
                    'reference_date' => '2026-12-10',
                ]))
                ->assertOk()
                ->assertViewHas('rangeLabel', $label)
                ->assertViewHas('attendanceLogs', fn ($logs) => $logs->total() === $matchingLogs);
        }

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', [
                'range' => 'week',
                'reference_date' => '2027-01-01',
            ]))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'Dec 28, 2026 – Jan 3, 2027');

        Carbon::setTestNow();
    }

    public function test_period_navigation_steps_by_month_and_preserves_employee_filter(): void
    {
        Carbon::setTestNow('2026-03-18 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', [
                'range' => 'month',
                'reference_date' => '2026-03-18',
                'employee_id' => $alice->emp_id,
            ]))
            ->assertOk()
            ->assertSee(route('admin.attendance.index', [
                'employee_id' => $alice->emp_id,
                'range' => 'month',
                'reference_date' => '2026-02-01',
            ]))
            ->assertSee(route('admin.attendance.index', [
                'employee_id' => $alice->emp_id,
                'range' => 'month',
                'reference_date' => '2026-04-01',
            ]))
            ->assertSee(route('admin.attendance.index', [
                'employee_id' => $alice->emp_id,
                'range' => 'month',
                'reference_date' => '2026-03-18',
            ]));

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', [
                'range' => 'month',
                'reference_date' => '2026-02-01',
                'employee_id' => $alice->emp_id,
            ]))
            ->assertOk()
            ->assertViewHas('rangeLabel', 'February 2026');

        Carbon::setTestNow();
    }

    public function test_admin_can_approve_a_completed_pending_time_sheet(): void
    {
        Carbon::setTestNow('2026-11-24 12:00:00');
        $admin = $this->employee('admin@example.com', 'admin');
        $alice = $this->employee('alice@example.com', 'employee', 'Alice Employee');
        $this->insertLog($alice, '2026-11-24 08:00:00', '2026-11-24 16:00:00', 30, 7.5);
        $timeLogId = DB::table('time_logs')->value('id');
        $filters = ['start_date' => '2026-11-24', 'end_date' => '2026-11-24'];

        $this->actingAs($admin)
            ->patch(route('admin.attendance.approve', ['timeLog' => $timeLogId] + $filters))
            ->assertRedirect(route('admin.attendance.index', $filters));

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLogId,
            'status' => 'approved',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', $filters))
            ->assertOk()
            ->assertSee('Time sheet approved.')
            ->assertSee('Approved')
            ->assertSee('Return to Pending')
            ->assertDontSee('Approve time sheet');

        Carbon::setTestNow();
    }

    public function test_admin_can_reject_a_completed_pending_time_sheet(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $this->insertLog($employee, '2026-11-24 08:00:00', '2026-11-24 16:00:00', 0, 8);
        $timeLogId = DB::table('time_logs')->value('id');

        $this->actingAs($admin)
            ->patch(route('admin.attendance.reject', $timeLogId))
            ->assertRedirect(route('admin.attendance.index'));

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLogId,
            'status' => 'rejected',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['start_date' => '2026-11-24', 'end_date' => '2026-11-24']))
            ->assertOk()
            ->assertSee('Time sheet rejected.')
            ->assertSee('Rejected')
            ->assertSee('Return to Pending')
            ->assertDontSee('Reject time sheet');
    }

    public function test_admin_can_return_approved_and_rejected_time_sheets_to_pending(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $this->insertLog($employee, '2026-11-24 08:00:00', '2026-11-24 12:00:00', 0, 4);
        $this->insertLog($employee, '2026-11-25 08:00:00', '2026-11-25 12:00:00', 0, 4);
        $timeLogIds = DB::table('time_logs')->orderBy('id')->pluck('id');
        DB::table('time_logs')->where('id', $timeLogIds[0])->update(['status' => 'approved']);
        DB::table('time_logs')->where('id', $timeLogIds[1])->update(['status' => 'rejected']);

        foreach ($timeLogIds as $timeLogId) {
            $this->actingAs($admin)
                ->patch(route('admin.attendance.pending', $timeLogId))
                ->assertRedirect(route('admin.attendance.index'));

            $this->assertDatabaseHas('time_logs', [
                'id' => $timeLogId,
                'status' => 'pending',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['start_date' => '2026-11-24', 'end_date' => '2026-11-25']))
            ->assertOk()
            ->assertSee('Approve time sheet')
            ->assertSee('Reject time sheet');
    }

    public function test_admin_cannot_approve_an_open_time_sheet(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $this->insertLog($employee, '2026-11-24 08:00:00', null, 0, null);
        $timeLogId = DB::table('time_logs')->value('id');

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['start_date' => '2026-11-24', 'end_date' => '2026-11-24']))
            ->assertOk()
            ->assertSee('In progress')
            ->assertDontSee('Approve time sheet');

        $this->actingAs($admin)
            ->patch(route('admin.attendance.approve', $timeLogId))
            ->assertRedirect(route('admin.attendance.index'))
            ->assertSessionHas('error', 'Only completed pending time sheets can be approved.');

        $this->actingAs($admin)
            ->patch(route('admin.attendance.reject', $timeLogId))
            ->assertRedirect(route('admin.attendance.index'))
            ->assertSessionHas('error', 'Only completed pending time sheets can be rejected.');

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLogId,
            'status' => 'pending',
        ]);
    }

    public function test_regular_employee_cannot_approve_a_time_sheet(): void
    {
        $employee = $this->employee('employee@example.com');
        $this->insertLog($employee, '2026-11-24 08:00:00', '2026-11-24 16:00:00', 0, 8);
        $timeLogId = DB::table('time_logs')->value('id');

        foreach (['approve', 'reject', 'pending'] as $action) {
            $this->actingAs($employee)
                ->patch(route('admin.attendance.' . $action, $timeLogId))
                ->assertForbidden();
        }

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLogId,
            'status' => 'pending',
        ]);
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
            ->get(route('admin.attendance.index', [
                'range' => 'week',
                'reference_date' => '2026-12-10',
            ]))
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
