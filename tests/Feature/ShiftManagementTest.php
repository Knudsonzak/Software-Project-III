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

    public function test_admin_can_create_edit_and_delete_a_weekly_shift(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $secondEmployee = $this->employee('second@example.com');

        $this->actingAs($admin)
            ->get(route('admin.shifts.create'))
            ->assertOk()
            ->assertSee('Create a shift')
            ->assertSee('Monday')
            ->assertSee('Sunday')
            ->assertSee('Create shift')
            ->assertSee('<select', false)
            ->assertSee('12:15 AM')
            ->assertSee('11:45 PM');

        $this->actingAs($admin)
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id, $secondEmployee->emp_id], [
                1 => ['enabled' => '1', 'start' => '09:00 AM', 'end' => '05:00 PM'],
                3 => ['enabled' => '1', 'start' => '10:00 AM', 'end' => '06:00 PM'],
            ]))
            ->assertRedirect(route('admin.shifts.index'));

        $shiftId = DB::table('shifts')->value('shift_id');
        $this->assertDatabaseHas('shifts', [
            'shift_id' => $shiftId,
            'name' => 'First shift',
        ]);
        $this->assertDatabaseHas('employee_shifts', ['shift_id' => $shiftId, 'emp_id' => $employee->emp_id]);
        $this->assertDatabaseHas('employee_shifts', ['shift_id' => $shiftId, 'emp_id' => $secondEmployee->emp_id]);
        $this->assertDatabaseHas('shift_days', [
            'shift_id' => $shiftId,
            'day_of_week' => 1,
            'expected_start' => '09:00:00',
            'expected_end' => '17:00:00',
        ]);
        $this->assertDatabaseHas('shift_days', [
            'shift_id' => $shiftId,
            'day_of_week' => 3,
            'expected_start' => '10:00:00',
            'expected_end' => '18:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.shifts.index'))
            ->assertOk()
            ->assertSee('First shift')
            ->assertSee('Test Employee')
            ->assertSee('Monday')
            ->assertSee('09:00 AM');

        $this->actingAs($admin)
            ->get(route('admin.shifts.edit', $shiftId))
            ->assertOk()
            ->assertSee('value="09:00 AM"', false)
            ->assertSee('Delete shift');

        $this->actingAs($admin)
            ->get(route('admin.shifts.confirm-delete', $shiftId))
            ->assertOk()
            ->assertSee('Delete shift')
            ->assertSee('Monday')
            ->assertSee('First shift');

        $this->actingAs($admin)
            ->put(route('admin.shifts.update', $shiftId), $this->schedule([$secondEmployee->emp_id], [
                5 => ['enabled' => '1', 'start' => '08:30 AM', 'end' => '04:30 PM'],
            ], 'Second shift'))
            ->assertRedirect(route('admin.shifts.index'));

        $this->assertDatabaseHas('shifts', ['shift_id' => $shiftId, 'name' => 'Second shift']);
        $this->assertDatabaseCount('employee_shifts', 1);
        $this->assertDatabaseHas('employee_shifts', ['shift_id' => $shiftId, 'emp_id' => $secondEmployee->emp_id]);
        $this->assertDatabaseMissing('employee_shifts', ['shift_id' => $shiftId, 'emp_id' => $employee->emp_id]);
        $this->assertDatabaseCount('shift_days', 1);
        $this->assertDatabaseHas('shift_days', [
            'shift_id' => $shiftId,
            'day_of_week' => 5,
            'expected_start' => '08:30:00',
            'expected_end' => '16:30:00',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.shifts.destroy', $shiftId))
            ->assertRedirect(route('admin.shifts.index'));

        $this->assertDatabaseMissing('shifts', ['shift_id' => $shiftId]);
        $this->assertDatabaseCount('shift_days', 0);
    }

    public function test_regular_employee_is_denied_shift_management_routes(): void
    {
        $employee = $this->employee('employee@example.com');
        $shiftId = $this->createShift($employee, [
            1 => ['start' => '09:00:00', 'end' => '17:00:00'],
        ]);

        $this->actingAs($employee)
            ->get(route('admin.shifts.index'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('admin.shifts.create'))
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('admin.shifts.edit', $shiftId))
            ->assertForbidden();

        $this->actingAs($employee)
            ->get(route('admin.shifts.confirm-delete', $shiftId))
            ->assertForbidden();

        $this->actingAs($employee)
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id], [
                1 => ['enabled' => '1', 'start' => '09:00 AM', 'end' => '05:00 PM'],
            ]))
            ->assertForbidden();

        $this->actingAs($employee)
            ->delete(route('admin.shifts.destroy', $shiftId))
            ->assertForbidden();
    }

    public function test_edit_preserves_unchecked_employees_and_days_after_validation_errors(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');
        $shiftId = $this->createShift($employee, [
            1 => ['start' => '09:00:00', 'end' => '17:00:00'],
        ]);

        $this->actingAs($admin)
            ->from(route('admin.shifts.edit', $shiftId))
            ->put(route('admin.shifts.update', $shiftId), [
                'name' => 'Test shift',
                'effective_from' => '2026-12-20',
                'effective_until' => '2026-12-19',
            ])->assertRedirect(route('admin.shifts.edit', $shiftId))
            ->assertSessionHasErrors(['employee_ids', 'days', 'effective_until']);

        $response = $this->get(route('admin.shifts.edit', $shiftId))->assertOk()
            ->assertSee('<details class="shift-effective-dates"  open', false);
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/name="employee_ids\[\]"\s+value="'.$employee->emp_id.'"\s*>/', $html);
        $this->assertMatchesRegularExpression('/name="days\[1\]\[enabled\]" value="1" data-day-toggle\s*>/', $html);
    }

    public function test_shift_times_are_validated_and_overnight_times_are_accepted(): void
    {
        $admin = $this->employee('admin@example.com', 'admin');
        $employee = $this->employee('employee@example.com');

        $this->actingAs($admin)
            ->from(route('admin.shifts.create'))
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id], [
                1 => ['enabled' => '1', 'start' => '09:10 AM', 'end' => '05:00 PM'],
            ]))
            ->assertRedirect(route('admin.shifts.create'))
            ->assertSessionHasErrors('days.1.start');

        $this->actingAs($admin)
            ->from(route('admin.shifts.create'))
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id], [
                1 => ['enabled' => '1', 'start' => '10:00 PM', 'end' => '10:00 PM'],
            ]))
            ->assertRedirect(route('admin.shifts.create'))
            ->assertSessionHasErrors('days.1.end');

        $this->actingAs($admin)
            ->from(route('admin.shifts.create'))
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id], [
                1 => ['enabled' => '1', 'start' => '10:00 PM', 'end' => ''],
            ]))
            ->assertRedirect(route('admin.shifts.create'))
            ->assertSessionHasErrors('days.1.end');

        $this->actingAs($admin)
            ->post(route('admin.shifts.store'), $this->schedule([$employee->emp_id], [
                6 => ['enabled' => '1', 'start' => '10:15 PM', 'end' => '06:30 AM'],
            ]))
            ->assertRedirect(route('admin.shifts.index'));

        $shiftId = DB::table('shifts')->value('shift_id');
        $this->assertDatabaseHas('shift_days', [
            'shift_id' => $shiftId,
            'day_of_week' => 6,
            'expected_start' => '22:15:00',
            'expected_end' => '06:30:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.shifts.index'))
            ->assertOk()
            ->assertSee('Ends next day');
    }

    public function test_clock_in_uses_weekday_schedule_and_grace_period(): void
    {
        $employee = $this->employee('employee@example.com');
        $shiftId = $this->createShift($employee, [
            4 => ['start' => '09:00:00', 'end' => '17:00:00'],
            6 => ['start' => '09:00:00', 'end' => '17:00:00'],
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
            'attendance_status' => 'wrong_day',
            'minutes_late' => 0,
        ]);

        $this->actingAs($employee)->post(route('clock-out'))->assertRedirect(route('dashboard'));
        $unscheduledEmployee = $this->employee('unscheduled@example.com');
        $this->actingAs($unscheduledEmployee)->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $unscheduledEmployee->emp_id,
            'clock_in' => '2026-12-11 09:06:00',
            'attendance_status' => 'unscheduled',
            'minutes_late' => 0,
        ]);
        $this->actingAs($unscheduledEmployee)->post(route('clock-out'))->assertRedirect(route('dashboard'));

        $this->travelTo(Carbon::parse('2026-12-12 09:07:00'));
        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-12 09:07:00',
            'attendance_status' => 'late',
            'minutes_late' => 7,
        ]);

        $this->assertDatabaseHas('shifts', ['shift_id' => $shiftId]);
    }

    public function test_clock_in_uses_the_closest_scheduled_shift_for_the_weekday(): void
    {
        $employee = $this->employee('employee@example.com');
        $this->createShift($employee, [
            4 => ['start' => '08:00:00', 'end' => '12:00:00'],
        ], 'Morning shift');
        $this->createShift($employee, [
            4 => ['start' => '14:00:00', 'end' => '18:00:00'],
        ], 'Afternoon shift');
        $this->travelTo(Carbon::parse('2026-12-10 14:07:00'));

        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-10 14:07:00',
            'attendance_status' => 'late',
            'minutes_late' => 7,
        ]);
    }

    public function test_clock_in_matches_an_ongoing_overnight_shift_from_the_previous_day(): void
    {
        $employee = $this->employee('employee@example.com');
        $this->createShift($employee, [
            1 => ['start' => '22:00:00', 'end' => '06:00:00'],
        ], 'Night shift');
        $this->travelTo(Carbon::parse('2026-12-08 02:00:00'));

        $this->actingAs($employee)->post(route('clock-in'))->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('time_logs', [
            'emp_id' => $employee->emp_id,
            'clock_in' => '2026-12-08 02:00:00',
            'attendance_status' => 'late',
            'minutes_late' => 240,
        ]);
    }

    public function test_employee_dashboard_shows_upcoming_weekly_shift_and_overnight_end(): void
    {
        $employee = $this->employee('employee@example.com');
        $this->createShift($employee, [
            1 => ['start' => '22:00:00', 'end' => '06:00:00'],
        ], 'Night shift');
        $this->travelTo(Carbon::parse('2026-12-07 12:00:00'));

        $this->actingAs($employee)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('My Schedule')
            ->assertSee('Night shift')
            ->assertSee('10:00 PM')
            ->assertSee('06:00 AM')
            ->assertSee('Ends next day');
    }

    private function schedule(array $employeeIds, array $days, string $name = 'First shift'): array
    {
        return [
            'name' => $name,
            'employee_ids' => $employeeIds,
            'days' => $days,
        ];
    }

    private function createShift(Employee $employee, array $days, string $name = 'Test shift'): int
    {
        return DB::transaction(function () use ($employee, $days, $name): int {
            $shiftId = DB::table('shifts')->insertGetId([
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ], 'shift_id');
            DB::table('employee_shifts')->insert([
                'emp_id' => $employee->emp_id,
                'shift_id' => $shiftId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($days as $dayOfWeek => $times) {
                DB::table('shift_days')->insert([
                    'shift_id' => $shiftId,
                    'day_of_week' => $dayOfWeek,
                    'expected_start' => $times['start'],
                    'expected_end' => $times['end'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $shiftId;
        });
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
