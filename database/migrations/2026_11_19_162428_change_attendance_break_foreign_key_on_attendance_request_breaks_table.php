<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 休憩記録削除時の外部キー制約を設定する。
     */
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

    /**
     * 外部キー制約を変更前の状態に戻す。
     */
    public function down(): void
    {
        Schema::table('attendance_request_breaks', function (Blueprint $table) {
            $table->dropForeign(['attendance_break_id']);

            $table->foreign('attendance_break_id')
                ->references('id')
                ->on('attendance_breaks')
                ->nullOnDelete();
        });
    }
};
