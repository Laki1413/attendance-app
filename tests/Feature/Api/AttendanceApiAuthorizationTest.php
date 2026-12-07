<?php

namespace Tests\Feature\Api;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceApiAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーが書き込み系APIを実行した場合に401が返ることを確認する。
     */
    public function test_unauthenticated_users_cannot_write_attendance_records(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $this->assertGuest();

        // 未認証状態での新規登録
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-12-02',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '新規登録',
        ]);

        $response->assertUnauthorized();

        $response->assertExactJson([
            'message' => 'Unauthenticated.',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);

        // 未認証状態での更新
        $response = $this->putJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id,
            [
                'clock_in' => '08:30:00',
                'clock_out' => '18:30:00',
                'comment' => '修正後の勤務',
            ]
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'message' => 'Unauthenticated.',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        // 未認証状態での削除
        $response = $this->deleteJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id
        );

        $response->assertUnauthorized();

        $response->assertExactJson([
            'message' => 'Unauthenticated.',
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
     * 認証済みユーザーが自分の勤怠情報を更新・削除できることを確認する。
     */
    public function test_authenticated_users_can_update_and_delete_their_own_attendance_records(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);
        $otherAttendanceRecord = $this->createAttendanceRecord($otherUser);

        Sanctum::actingAs($user, ['*']);

        // 自分の勤怠情報の更新
        $response = $this->putJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id,
            [
                'clock_in' => '08:30:00',
                'clock_out' => '18:30:00',
                'comment' => '修正後の勤務',
            ]
        );

        $response->assertOk();

        $response->assertJsonPath('data.id', $attendanceRecord->id);
        $response->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '修正後の勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 2);

        // 自分の勤怠情報の削除
        $response = $this->deleteJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id
        );

        $response->assertNoContent();

        $this->assertDatabaseMissing('attendance_records', [
            'id' => $attendanceRecord->id,
        ]);

        // 他ユーザーの勤怠情報に影響がないことを確認
        $this->assertDatabaseHas('attendance_records', [
            'id' => $otherAttendanceRecord->id,
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    /**
     * 他ユーザーの勤怠情報を更新・削除しようとした場合に403が返ることを確認する。
     */
    public function test_users_cannot_update_or_delete_other_users_attendance_records(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);
        $otherAttendanceRecord = $this->createAttendanceRecord($otherUser);

        Sanctum::actingAs($user, ['*']);

        // 他ユーザーの勤怠情報の更新
        $response = $this->putJson(
            '/api/v1/attendance-records/'.$otherAttendanceRecord->id,
            [
                'clock_in' => '08:30:00',
                'clock_out' => '18:30:00',
                'comment' => '修正後の勤務',
            ]
        );

        $response->assertForbidden();

        $response->assertExactJson([
            'error' => 'この操作を実行する権限がありません。',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $otherAttendanceRecord->id,
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        // 他ユーザーの勤怠情報の削除
        $response = $this->deleteJson(
            '/api/v1/attendance-records/'.$otherAttendanceRecord->id
        );

        $response->assertForbidden();

        $response->assertExactJson([
            'error' => 'この操作を実行する権限がありません。',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $otherAttendanceRecord->id,
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        // 自分の勤怠情報にも影響がないことを確認
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseCount('attendance_records', 2);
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
