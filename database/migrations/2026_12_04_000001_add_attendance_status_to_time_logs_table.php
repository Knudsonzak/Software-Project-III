<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('time_logs', function (Blueprint $table) {
            $table->enum('attendance_status', ['on_time', 'late', 'unscheduled'])
                ->default('unscheduled');
            $table->unsignedInteger('minutes_late')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('time_logs', function (Blueprint $table) {
            $table->dropColumn(['attendance_status', 'minutes_late']);
        });
    }
};
