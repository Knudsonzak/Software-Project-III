<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_delete_a_shift(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');

        $this->actingAs($admin)
            ->post(route('admin.shifts.store'), [
                'emp_id' => $employee->emp_id,
                'work_date' => '2026-12-10',
                'expected_start' => '09:00',
                'expected_end' => '17:00',
            ])
            ->assertRedirect(route('admin.shifts.index'));

        $shiftId = DB::table('shifts')->value('shift_id');
        $createdShift = DB::table('shifts')->where('shift_id', $shiftId)->first();
        $this->assertSame($employee->emp_id, $createdShift->emp_id);
        $this->assertSame('2026-12-10', Carbon::parse($createdShift->work_date)->toDateString());
        $this->assertSame('09:00', substr($createdShift->expected_start, 0, 5));
        $this->assertSame('17:00', substr($createdShift->expected_end, 0, 5));

        $this->actingAs($admin)
            ->get(route('admin.shifts.index'))
            ->assertOk()
            ->assertSee('Admin Schedule')
            ->assertSee('Test Employee');

        $this->actingAs($admin)
            ->put(route('admin.shifts.update', $shiftId), [
                'emp_id' => $employee->emp_id,
                'work_date' => '2026-12-11',
                'expected_start' => '10:00',
                'expected_end' => '18:00',
            ])
            ->assertRedirect(route('admin.shifts.index'));

        $updatedShift = DB::table('shifts')->where('shift_id', $shiftId)->first();
        $this->assertSame('2026-12-11', Carbon::parse($updatedShift->work_date)->toDateString());

        $this->actingAs($admin)
            ->delete(route('admin.shifts.destroy', $shiftId))
            ->assertRedirect(route('admin.shifts.index'));

        $this->assertDatabaseMissing('shifts', ['shift_id' => $shiftId]);
    }

    public function test_employee_is_denied_shift_management_routes(): void
    {
        $employee = $this->employee('employee@example.com');

        $this->actingAs($employee)
            ->get(route('admin.shifts.index'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('admin.shifts.store'), [
                'emp_id' => $employee->emp_id,
                'work_date' => '2026-12-10',
                'expected_start' => '09:00',
                'expected_end' => '17:00',
            ])
            ->assertForbidden();
    }

    public function test_clock_in_uses_scheduled_shift_grace_period_and_marks_unscheduled_punches(): void
    {
        $employee = $this->employee('employee@example.com');
        DB::table('shifts')->insert([
            'emp_id' => $employee->emp_id,
            'work_date' => '2026-12-10',
            'expected_start' => '09:00:00',
            'expected_end' => '17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->travelTo(Carbon::parse('2026-12-10 09:05:00'));
        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-10 09:05:00',
            'attendance_status' => 'on_time',
            'minutes_late' => 0,
        ]);

        $this->actingAs($employee)->post(route('clock-out'))->assertRedirect(route('dashboard'));
        $this->travelTo(Carbon::parse('2026-12-11 09:06:00'));
        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-11 09:06:00',
            'attendance_status' => 'unscheduled',
            'minutes_late' => 0,
        ]);

        $this->actingAs($employee)->post(route('clock-out'))->assertRedirect(route('dashboard'));
        DB::table('shifts')->insert([
            'emp_id' => $employee->emp_id,
            'work_date' => '2026-12-12',
            'expected_start' => '09:00:00',
            'expected_end' => '17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->travelTo(Carbon::parse('2026-12-12 09:07:00'));
        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-12 09:07:00',
            'attendance_status' => 'late',
            'minutes_late' => 7,
        ]);
    }

    public function test_schedule_is_visible_to_its_employee_and_attendance_labels_are_rendered(): void
    {
        $employee = $this->employee('employee@example.com');
        DB::table('shifts')->insert([
            'emp_id' => $employee->emp_id,
            'work_date' => today()->addDay()->toDateString(),
            'expected_start' => '09:00:00',
            'expected_end' => '17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($employee)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('My Schedule')
            ->assertSee('9:00 AM')
            ->assertSee('5:00 PM');
    }

    public function test_late_status_and_minutes_are_visible_in_attendance_and_timesheet(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        DB::table('time_logs')->insert([
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-10 09:07:00',
            'status' => 'pending',
            'attendance_status' => 'late',
            'minutes_late' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.attendance.index', ['start_date' => '2026-12-10', 'end_date' => '2026-12-10']))
            ->assertOk()
            ->assertSee('Late')
            ->assertSee('7 min');

        $this->actingAs($employee)
            ->get(route('timesheet', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Late')
            ->assertSee('7 min');
    }

    private function employee(string $email, string $role = 'employee'): Employee
    {
        return Employee::create([
            'name' => 'Test '.ucfirst($role),
            'email' => $email,
            'password' => 'password123',
            'salary' => 50000,
            'role' => $role,
        ]);
    }
}
