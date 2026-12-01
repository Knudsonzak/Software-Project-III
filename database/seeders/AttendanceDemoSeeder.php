<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendanceDemoSeeder extends Seeder
{
    public function run(): void
    {
        $employees = collect([
            ['name' => 'Avery Morgan (Demo)', 'email' => 'avery.morgan@example.test'],
            ['name' => 'Cameron Lee (Demo)', 'email' => 'cameron.lee@example.test'],
            ['name' => 'Riley Patel (Demo)', 'email' => 'riley.patel@example.test'],
            ['name' => 'Jordan Kim (Demo)', 'email' => 'jordan.kim@example.test'],
        ])->map(fn (array $details): Employee => Employee::firstOrCreate(
            ['email' => $details['email']],
            [
                'name' => $details['name'],
                'password' => Str::random(48),
                'salary' => 50000,
                'role' => 'employee',
            ],
        ));

        $now = now();

        foreach (range(6, 0) as $daysAgo) {
            $date = $now->copy()->startOfDay()->subDays($daysAgo);

            foreach ($employees as $index => $employee) {
                if ($daysAgo === 0 && $index === 3) {
                    continue;
                }

                $clockIn = $date->copy()->setTime(8, $index * 30);
                $clockOut = null;
                $hours = null;
                $status = 'pending';

                if ($daysAgo > 0 || $index > 0) {
                    $scheduledClockOut = $date->copy()->setTime(16, $index * 10);
                    $clockOut = $daysAgo === 0 ? $now->copy()->startOfHour() : $scheduledClockOut;

                    if ($clockOut->lte($clockIn)) {
                        continue;
                    }

                    if ($clockOut->gt($scheduledClockOut)) {
                        $clockOut = $scheduledClockOut;
                    }

                    $workedSeconds = max(
                        0,
                        $clockOut->getTimestamp() - $clockIn->getTimestamp() - (30 * 60),
                    );
                    $hours = round($workedSeconds / 3600, 2);
                    $status = 'approved';
                }

                DB::table('time_logs')->updateOrInsert(
                    [
                        'emp_id' => $employee->emp_id,
                        'clock_in' => $clockIn->format('Y-m-d H:i:s'),
                    ],
                    [
                        'clock_out' => $clockOut?->format('Y-m-d H:i:s'),
                        'break_minutes' => 30,
                        'hours' => $hours,
                        'status' => $status,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                );
            }
        }
    }
}
