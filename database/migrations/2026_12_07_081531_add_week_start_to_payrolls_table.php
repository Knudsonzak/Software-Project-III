<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            if (!Schema::hasColumn('payrolls', 'week_start')) {
                $table->date('week_start')->nullable()->after('emp_id');
            }
            $table->unique(['emp_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropForeign(['emp_id']);
            $table->dropUnique(['emp_id', 'week_start']);
            if (Schema::hasColumn('payrolls', 'week_start')) {
                $table->dropColumn('week_start');
            }
            $table->foreign('emp_id')->references('emp_id')->on('employees')->onDelete('cascade');
        });
    }
};