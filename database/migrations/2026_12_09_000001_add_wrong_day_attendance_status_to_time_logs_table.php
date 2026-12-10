<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_logs', function (Blueprint $table) {
            $table->enum('attendance_status', ['on_time', 'late', 'unscheduled', 'wrong_day'])
                ->default('unscheduled')
                ->change();
        });
    }

    public function down(): void
    {
        DB::table('time_logs')
            ->where('attendance_status', 'wrong_day')
            ->update(['attendance_status' => 'unscheduled']);

        Schema::table('time_logs', function (Blueprint $table) {
            $table->enum('attendance_status', ['on_time', 'late', 'unscheduled'])
                ->default('unscheduled')
                ->change();
        });
    }
};
