<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\TimeLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeTimesheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_clock_out_saves_overnight_hours_with_breaks_and_seconds(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $id = $this->log($employee, '2026-11-20 22:15:30', null, 45);
        $otherId = $this->log($other, '2026-11-20 22:00:00', null, 0);
        $this->travelTo(Carbon::parse('2026-11-21 06:31:45'));

        $this->actingAs($employee)->post(route('clock-out'))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('time_logs', [
            'id' => $id,
            'clock_out' => '2026-11-21 06:31:45',
            'hours' => 7.52,
        ]);
        $this->assertDatabaseHas('time_logs', ['id' => $otherId, 'clock_out' => null, 'hours' => null]);
    }

    public function test_clock_out_never_saves_negative_hours_when_break_exceeds_elapsed_time(): void
    {
        $employee = $this->employee('employee@example.com');
        $id = $this->log($employee, '2026-11-20 08:00:00', null, 90);
        $this->travelTo(Carbon::parse('2026-11-20 09:00:00'));

        $this->actingAs($employee)->post(route('clock-out'))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('time_logs', ['id' => $id, 'hours' => 0]);
    }

    public function test_timesheet_shows_only_own_entries_and_complete_week_totals(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $this->log($employee, '2026-10-31 22:00:00', '2026-11-01 02:00:00', 30, 3.5);
        $this->log($employee, '2026-11-01 08:00:00', '2026-11-01 10:00:00', 0, 2);
        $this->log($employee, '2026-11-01 12:00:00', '2026-11-01 13:30:00', 0, 1.5);
        $this->log($employee, '2026-11-02 09:00:00', '2026-11-02 10:15:00', 15);
        $this->log($employee, '2026-11-03 08:00:00', null, 0);
        $this->log($employee, '2026-11-30 08:00:00', '2026-11-30 09:00:00', 0, 1);
        $this->log($employee, '2026-12-01 08:00:00', '2026-12-01 12:00:00', 0, 4);
        $this->log($other, '2026-11-01 04:32:00', '2026-11-01 15:32:00', 0, 11);

        $this->actingAs($employee)
            ->get(route('timesheet', ['month' => '2026-11', 'emp_id' => $other->emp_id]))
            ->assertOk()
            ->assertSee('November 2026')
            ->assertSee('Nov 1, 2026 3:00 AM')
            ->assertSee('In progress')
            ->assertDontSee('Nov 1, 2026 4:32 AM')
            ->assertDontSee('11.00 hrs')
            ->assertViewHas('logs', fn ($logs) => $logs->count() === 5 && $logs->every(fn ($log) => $log->emp_id === $employee->emp_id))
            ->assertViewHas('dailyHours', fn ($hours) => $hours->get('2026-11-01') == 3.5
                && $hours->get('2026-11-02') == 1
                && ! $hours->has('2026-11-03'))
            ->assertViewHas('weeklyHours', fn ($hours) => $hours->get('2026-10-26') == 7
                && $hours->get('2026-11-02') == 1
                && $hours->get('2026-11-30') == 5)
            ->assertSee('7.00 hrs')
            ->assertSee('1.00 hrs')
            ->assertSee('5.00 hrs');
    }

    public function test_timesheet_access_and_month_validation(): void
    {
        $this->get(route('timesheet'))->assertRedirect(route('login'));
        $admin = $this->employee('admin@example.com', 'admin');
        $this->actingAs($admin)->get(route('timesheet'))->assertForbidden();

        $employee = $this->employee('employee@example.com');
        $this->actingAs($employee)
            ->get(route('timesheet', ['month' => 'invalid']))
            ->assertSessionHasErrors('month');

        $this->get(route('timesheet', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('No time entries for this month.')
            ->assertSee('month=2026-11')
            ->assertSee('month=2027-01');
    }

    public function test_timesheet_calendar_shows_only_the_employees_own_scheduled_shifts(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $this->createShift($employee, 'My scheduled shift', 1, '09:00:00', '17:00:00');
        $this->createShift($other, 'Other employee shift', 1, '10:00:00', '18:00:00');

        $this->actingAs($employee)
            ->get(route('timesheet', ['month' => '2026-12', 'emp_id' => $other->emp_id]))
            ->assertOk()
            ->assertSee('My scheduled shift')
            ->assertSee('9:00 AM')
            ->assertSee('5:00 PM')
            ->assertDontSee('Other employee shift')
            ->assertViewHas('scheduledShifts', fn ($shifts) => $shifts->has('2026-12-14')
                && $shifts->get('2026-12-14')->count() === 1);
    }

    public function test_timesheet_displays_late_badge_with_minutes_late(): void
    {
        $employee = $this->employee('employee@example.com');
        $logId = $this->log($employee, '2026-11-24 09:07:00', '2026-11-24 17:00:00', 0, 7.88);
        DB::table('time_logs')->where('id', $logId)->update([
            'attendance_status' => 'late',
            'minutes_late' => 7,
        ]);
        $wrongDayLogId = $this->log($employee, '2026-11-25 09:00:00', '2026-11-25 17:00:00', 0, 8);
        DB::table('time_logs')->where('id', $wrongDayLogId)->update([
            'attendance_status' => 'wrong_day',
        ]);

        $this->actingAs($employee)
            ->get(route('timesheet', ['month' => '2026-11']))
            ->assertOk()
            ->assertSee('Late')
            ->assertSee('7 min')
            ->assertSee('Wrong day');
    }

    public function test_model_splits_completed_overnight_shift_across_calendar_dates(): void
    {
        $employee = $this->employee('employee@example.com');
        $this->log($employee, '2026-12-14 22:45:00', '2026-12-15 10:08:00', 0, 11.38);
        $start = Carbon::parse('2026-12-14')->startOfDay();
        $end = Carbon::parse('2026-12-16')->startOfDay();

        $dailyHours = TimeLog::dailyHoursFor($employee->emp_id, $start, $end);

        $this->assertEquals(6.25, $dailyHours->get('2026-12-14'));
        $this->assertEquals(5.13, $dailyHours->get('2026-12-15'));
    }

    public function test_model_aggregates_only_requested_employee_and_date_range(): void
    {
        $employee = $this->employee('employee@example.com');
        $other = $this->employee('other@example.com');
        $this->log($employee, '2026-11-01 08:00:00', '2026-11-01 10:00:00', 0, 2);
        $this->log($employee, '2026-11-02 08:00:00', '2026-11-02 09:00:00', 0, 1);
        $this->log($other, '2026-11-01 08:00:00', '2026-11-01 18:00:00', 0, 10);
        $start = Carbon::parse('2026-10-26');
        $end = Carbon::parse('2026-11-02');

        $this->assertEquals(['2026-11-01' => 2], TimeLog::dailyHoursFor($employee->emp_id, $start, $end)->all());
        $this->assertEquals(['2026-10-26' => 2], TimeLog::weeklyHoursFor($employee->emp_id, $start, $end)->all());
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

    private function log(Employee $employee, string $clockIn, ?string $clockOut, int $breakMinutes, ?float $hours = null): int
    {
        return DB::table('time_logs')->insertGetId([
            'emp_id' => $employee->emp_id,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'break_minutes' => $breakMinutes,
            'hours' => $hours,
            'status' => 'pending',
        ]);
    }

    private function createShift(Employee $employee, string $name, int $dayOfWeek, string $start, string $end): void
    {
        $shiftId = DB::table('shifts')->insertGetId([
            'name' => $name,
            'effective_from' => '2026-12-14',
            'effective_until' => '2026-12-14',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'shift_id');
        DB::table('employee_shifts')->insert([
            'emp_id' => $employee->emp_id,
            'shift_id' => $shiftId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('shift_days')->insert([
            'shift_id' => $shiftId,
            'day_of_week' => $dayOfWeek,
            'expected_start' => $start,
            'expected_end' => $end,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
