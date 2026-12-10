<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_shifts', function (Blueprint $table) {
            $table->id('employee_shift_id');
            $table->unsignedBigInteger('emp_id');
            $table->unsignedBigInteger('shift_id');
            $table->timestamps();

            $table->foreign('emp_id')->references('emp_id')->on('employees')->cascadeOnDelete();
            $table->foreign('shift_id')->references('shift_id')->on('shifts')->cascadeOnDelete();
            $table->unique(['emp_id', 'shift_id']);
        });

        DB::table('shifts')
            ->orderBy('shift_id')
            ->chunk(100, function ($shifts): void {
                foreach ($shifts as $shift) {
                    DB::table('employee_shifts')->insert([
                        'emp_id' => $shift->emp_id,
                        'shift_id' => $shift->shift_id,
                        'created_at' => $shift->created_at,
                        'updated_at' => $shift->updated_at,
                    ]);
                }
            });

        Schema::table('shifts', function (Blueprint $table) {
            $table->dropForeign(['emp_id']);
            $table->dropColumn('emp_id');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedBigInteger('emp_id')->nullable();
        });

        $lastShiftId = DB::table('shifts')->max('shift_id');

        DB::table('shifts')
            ->where('shift_id', '<=', $lastShiftId)
            ->chunkById(100, function ($shifts): void {
                foreach ($shifts as $shift) {
                    $assignments = DB::table('employee_shifts')
                        ->where('shift_id', $shift->shift_id)
                        ->orderBy('employee_shift_id')
                        ->get();

                    if ($assignments->isEmpty()) {
                        DB::table('shifts')
                            ->where('shift_id', $shift->shift_id)
                            ->delete();

                        continue;
                    }

                    foreach ($assignments as $index => $assignment) {
                        if ($index === 0) {
                            DB::table('shifts')
                                ->where('shift_id', $shift->shift_id)
                                ->update(['emp_id' => $assignment->emp_id]);

                            continue;
                        }

                        $newShiftId = DB::table('shifts')->insertGetId([
                            'emp_id' => $assignment->emp_id,
                            'name' => $shift->name,
                            'effective_from' => $shift->effective_from,
                            'effective_until' => $shift->effective_until,
                            'created_at' => $shift->created_at,
                            'updated_at' => $shift->updated_at,
                        ], 'shift_id');

                        $days = DB::table('shift_days')
                            ->where('shift_id', $shift->shift_id)
                            ->get(['day_of_week', 'expected_start', 'expected_end', 'created_at', 'updated_at']);

                        foreach ($days as $day) {
                            DB::table('shift_days')->insert([
                                'shift_id' => $newShiftId,
                                'day_of_week' => $day->day_of_week,
                                'expected_start' => $day->expected_start,
                                'expected_end' => $day->expected_end,
                                'created_at' => $day->created_at,
                                'updated_at' => $day->updated_at,
                            ]);
                        }
                    }
                }
            }, 'shift_id');

        Schema::table('shifts', function (Blueprint $table) {
            $table->foreign('emp_id')->references('emp_id')->on('employees')->cascadeOnDelete();
        });

        Schema::dropIfExists('employee_shifts');
    }
};
