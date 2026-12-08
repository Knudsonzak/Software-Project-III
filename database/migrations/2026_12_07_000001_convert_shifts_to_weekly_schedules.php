<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->string('name')->default('Weekly schedule');
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
        });

        Schema::create('shift_days', function (Blueprint $table) {
            $table->id('shift_day_id');
            $table->unsignedBigInteger('shift_id');
            $table->unsignedTinyInteger('day_of_week');
            $table->time('expected_start');
            $table->time('expected_end');
            $table->timestamps();

            $table->foreign('shift_id')
                ->references('shift_id')
                ->on('shifts')
                ->cascadeOnDelete();
            $table->unique(['shift_id', 'day_of_week']);
        });

        DB::table('shifts')
            ->orderBy('shift_id')
            ->chunk(100, function ($shifts): void {
                foreach ($shifts as $shift) {
                    $workDate = Carbon::parse($shift->work_date);

                    DB::table('shift_days')->insert([
                        'shift_id' => $shift->shift_id,
                        'day_of_week' => $workDate->dayOfWeekIso,
                        'expected_start' => $shift->expected_start,
                        'expected_end' => $shift->expected_end,
                        'created_at' => $shift->created_at,
                        'updated_at' => $shift->updated_at,
                    ]);

                    DB::table('shifts')
                        ->where('shift_id', $shift->shift_id)
                        ->update([
                            'name' => 'Schedule for '.$workDate->toDateString(),
                            'effective_from' => $workDate->toDateString(),
                            'effective_until' => $workDate->toDateString(),
                        ]);
                }
            });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['work_date', 'expected_start', 'expected_end']);
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->date('work_date')->nullable();
            $table->time('expected_start')->nullable();
            $table->time('expected_end')->nullable();
        });

        $lastShiftId = DB::table('shifts')->max('shift_id');

        DB::table('shifts')
            ->where('shift_id', '<=', $lastShiftId)
            ->chunkById(100, function ($shifts): void {
                foreach ($shifts as $shift) {
                    $days = DB::table('shift_days')
                        ->where('shift_id', $shift->shift_id)
                        ->orderBy('day_of_week')
                        ->get();
                    $first = true;

                    foreach ($days as $day) {
                        $workDate = Carbon::parse($shift->effective_from ?? today()->toDateString())
                            ->startOfDay();
                        $daysUntilShift = ((int) $day->day_of_week - $workDate->dayOfWeekIso + 7) % 7;
                        $workDate->addDays($daysUntilShift);

                        if ($shift->effective_until !== null && $workDate->gt(Carbon::parse($shift->effective_until))) {
                            continue;
                        }

                        $legacyShift = [
                            'work_date' => $workDate->toDateString(),
                            'expected_start' => $day->expected_start,
                            'expected_end' => $day->expected_end,
                        ];

                        if ($first) {
                            DB::table('shifts')
                                ->where('shift_id', $shift->shift_id)
                                ->update($legacyShift);
                            $first = false;
                        } else {
                            DB::table('shifts')->insert($legacyShift + [
                                'emp_id' => $shift->emp_id,
                                'created_at' => $shift->created_at,
                                'updated_at' => $shift->updated_at,
                            ]);
                        }
                    }
                }
            }, 'shift_id');

        Schema::dropIfExists('shift_days');

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['name', 'effective_from', 'effective_until']);
        });
    }
};
