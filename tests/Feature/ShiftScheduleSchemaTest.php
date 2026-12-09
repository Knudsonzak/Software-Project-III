<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShiftScheduleSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_shift_schedule_and_weekday_tables_are_created(): void
    {
        $this->assertTrue(Schema::hasColumns('shifts', [
            'shift_id',
            'name',
            'effective_from',
            'effective_until',
        ]));
        $this->assertFalse(Schema::hasColumn('shifts', 'emp_id'));
        $this->assertFalse(Schema::hasColumns('shifts', [
            'work_date',
            'expected_start',
            'expected_end',
        ]));
        $this->assertTrue(Schema::hasColumns('employee_shifts', [
            'employee_shift_id',
            'emp_id',
            'shift_id',
        ]));
        $this->assertTrue(Schema::hasColumns('shift_days', [
            'shift_day_id',
            'shift_id',
            'day_of_week',
            'expected_start',
            'expected_end',
        ]));
    }
}
