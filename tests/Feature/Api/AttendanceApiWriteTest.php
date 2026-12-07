<?php

namespace Tests\Feature\Api;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceApiWriteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * APIから勤怠情報を新規登録できることを確認する。
     */
    public function test_attendance_record_can_be_created(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);

        $attendanceRecord = $user->attendanceRecords()->firstOrFail();

        $response->assertJsonPath('data.id', $attendanceRecord->id);
        $response->assertJsonPath('data.user_id', $user->id);
        $response->assertJsonPath('data.user_name', $user->name);
        $response->assertJsonPath('data.date', '2026-12-01');
        $response->assertJsonPath('data.clock_in', '09:00:00');
        $response->assertJsonPath('data.clock_out', '18:00:00');
        $response->assertJsonPath('data.comment', '通常勤務');
    }

    /**
     * 必須項目が欠落している場合に422と日本語のエラーメッセージが返ることを確認する。
     */
    public function test_creation_fails_with_missing_required_fields(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', []);

        $response->assertUnprocessable();

        $response->assertJsonStructure([
            'message',
            'errors' => [
                'date',
                'clock_in',
            ],
        ]);

        $response->assertJsonValidationErrors([
            'date' => '勤怠日は必須です。',
            'clock_in' => '出勤時刻は必須です。',
        ]);

        $response->assertJsonPath('errors.date.0', '勤怠日は必須です。');
        $response->assertJsonPath('errors.clock_in.0', '出勤時刻は必須です。');

        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * APIから既存の勤怠情報を更新できることを確認する。
     */
    public function test_attendance_record_can_be_updated(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        Sanctum::actingAs($user, ['*']);

        $response = $this->putJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id,
            [
                'date' => '2026-12-02',
                'clock_in' => '08:30:00',
                'clock_out' => '18:30:00',
                'comment' => '修正後の勤務',
            ]
        );

        $response->assertOk();

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-02',
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '修正後の勤務',
        ]);

        $this->assertDatabaseMissing('attendance_records', [
            'id' => $attendanceRecord->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);

        $response->assertJsonPath('data.id', $attendanceRecord->id);
        $response->assertJsonPath('data.user_id', $user->id);
        $response->assertJsonPath('data.date', '2026-12-02');
        $response->assertJsonPath('data.clock_in', '08:30:00');
        $response->assertJsonPath('data.clock_out', '18:30:00');
        $response->assertJsonPath('data.comment', '修正後の勤務');
    }

    /**
     * 存在しない勤怠情報を更新しようとした場合に404が返ることを確認する。
     */
    public function test_updating_nonexistent_attendance_record_returns_not_found(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        Sanctum::actingAs($user, ['*']);

        $this->assertDatabaseMissing('attendance_records', [
            'id' => 99999,
        ]);

        $response = $this->putJson(
            '/api/v1/attendance-records/99999',
            [
                'date' => '2026-12-02',
                'clock_in' => '08:30:00',
                'clock_out' => '18:30:00',
                'comment' => '修正後の勤務',
            ]
        );

        $response->assertNotFound();

        $response->assertExactJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    /**
     * APIから既存の勤怠情報を削除できることを確認する。
     */
    public function test_attendance_record_can_be_deleted(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        Sanctum::actingAs($user, ['*']);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
        ]);

        $response = $this->deleteJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id
        );

        $response->assertNoContent();

        $this->assertDatabaseMissing('attendance_records', [
            'id' => $attendanceRecord->id,
        ]);

        $this->assertDatabaseCount('attendance_records', 0);
    }

    /**
     * 存在しない勤怠情報を削除しようとした場合に404が返ることを確認する。
     */
    public function test_deleting_nonexistent_attendance_record_returns_not_found(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        Sanctum::actingAs($user, ['*']);

        $this->assertDatabaseMissing('attendance_records', [
            'id' => 99999,
        ]);

        $response = $this->deleteJson(
            '/api/v1/attendance-records/99999'
        );

        $response->assertNotFound();

        $response->assertExactJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    /**
     * テスト用の勤怠情報を作成する。
     */
    private function createAttendanceRecord(User $user): AttendanceRecord
    {
        return $user->attendanceRecords()->create([
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);
    }
}
