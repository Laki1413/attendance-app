<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_request_breaks', function (Blueprint $table) {
            $table->dropForeign(['attendance_break_id']);

            $table->foreign('attendance_break_id')
                ->references('id')
                ->on('attendance_breaks')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_request_breaks', function (Blueprint $table) {
            $table->dropForeign(['attendance_break_id']);

            $table->foreign('attendance_break_id')
                ->references('id')
                ->on('attendance_breaks')
                ->cascadeOnDelete();
        });
    }
};
