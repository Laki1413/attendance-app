<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceApiReadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 公開APIから勤怠一覧をJSON形式で取得できることを確認する。
     */
    public function test_attendance_records_can_be_retrieved(): void
    {
        $this->seed(AttendanceApiReadTestSeeder::class);

        $firstUser = User::where('email', 'user1@example.com')->firstOrFail();
        $secondUser = User::where('email', 'user2@example.com')->firstOrFail();

        $firstRecord = $firstUser->attendanceRecords()->firstOrFail();
        $secondRecord = $secondUser->attendanceRecords()->firstOrFail();

        $this->assertGuest();

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();

        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'user_id',
                    'user_name',
                    'date',
                    'clock_in',
                    'clock_out',
                    'total_time',
                    'total_break_time',
                    'comment',
                ],
            ],
            'meta' => [
                'current_page',
                'last_page',
                'per_page',
                'total',
            ],
        ]);

        $this->assertIsArray($response->json('data'));

        $response->assertJsonCount(2, 'data');

        $response->assertJsonFragment([
            'id' => $firstRecord->id,
            'user_id' => $firstUser->id,
            'user_name' => 'テストユーザーA',
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'total_time' => '08:00',
            'total_break_time' => '01:00',
            'comment' => '通常勤務',
        ]);

        $response->assertJsonFragment([
            'id' => $secondRecord->id,
            'user_id' => $secondUser->id,
            'user_name' => 'テストユーザーB',
            'date' => '2026-12-02',
            'clock_in' => '08:30:00',
            'clock_out' => '17:30:00',
            'total_time' => '07:45',
            'total_break_time' => '01:15',
            'comment' => '早出勤務',
        ]);

        $response->assertJsonPath('meta.current_page', 1);
        $response->assertJsonPath('meta.last_page', 1);
        $response->assertJsonPath('meta.per_page', 20);
        $response->assertJsonPath('meta.total', 2);
    }

    /**
     * 公開APIからユーザー・休憩・修正申請を含む勤怠詳細を取得できることを確認する。
     */
    public function test_attendance_record_details_can_be_retrieved(): void
    {
        $user = User::factory()->create([
            'name' => 'テストユーザー',
            'admin_status' => 0,
        ]);

        $attendanceRecord = $user->attendanceRecords()->create([
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $attendanceBreak = $attendanceRecord->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $attendanceRequest = $attendanceRecord->attendanceRequests()->create([
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻時刻の修正申請',
            'approval_status' => '承認待ち',
        ]);

        $this->assertGuest();

        $response = $this->getJson(
            '/api/v1/attendance-records/'.$attendanceRecord->id
        );

        $response->assertOk();

        $response->assertJsonStructure([
            'data' => [
                'id',
                'user' => [
                    'id',
                    'name',
                ],
                'date',
                'clock_in',
                'clock_out',
                'breaks' => [
                    '*' => [
                        'id',
                        'break_in',
                        'break_out',
                    ],
                ],
                'applications' => [
                    '*' => [
                        'id',
                        'attendance_record_id',
                        'clock_in',
                        'clock_out',
                        'comment',
                        'approval_status',
                    ],
                ],
                'comment',
            ],
        ]);

        $response->assertJsonPath('data.id', $attendanceRecord->id);
        $response->assertJsonPath('data.date', '2026-12-01');
        $response->assertJsonPath('data.clock_in', '09:00:00');
        $response->assertJsonPath('data.clock_out', '18:00:00');
        $response->assertJsonPath('data.comment', '通常勤務');

        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.user.name', 'テストユーザー');

        $response->assertJsonCount(1, 'data.breaks');

        $response->assertJsonPath('data.breaks.0.id', $attendanceBreak->id);
        $response->assertJsonPath('data.breaks.0.break_in', '12:00:00');
        $response->assertJsonPath('data.breaks.0.break_out', '13:00:00');

        $response->assertJsonCount(1, 'data.applications');

        $response->assertJsonPath('data.applications.0.id', $attendanceRequest->id);
        $response->assertJsonPath('data.applications.0.attendance_record_id', $attendanceRecord->id);
        $response->assertJsonPath('data.applications.0.clock_in', '08:30:00');
        $response->assertJsonPath('data.applications.0.clock_out', '18:30:00');
        $response->assertJsonPath('data.applications.0.comment', '打刻時刻の修正申請');
        $response->assertJsonPath('data.applications.0.approval_status', '承認待ち');
    }

    /**
     * 存在しない勤怠IDを指定した場合に404とエラーJSONが返ることを確認する。
     */
    public function test_nonexistent_attendance_record_returns_not_found(): void
    {
        $this->assertGuest();

        $this->assertDatabaseMissing('attendance_records', [
            'id' => 99999,
        ]);

        $response = $this->getJson('/api/v1/attendance-records/99999');

        $response->assertNotFound();

        $response->assertExactJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);
    }
}

/**
 * 公開APIの勤怠一覧取得テスト用Seeder。
 */
class AttendanceApiReadTestSeeder extends Seeder
{
    /**
     * テスト用のユーザー・勤怠・休憩データを作成する。
     */
    public function run(): void
    {
        $firstUser = User::factory()->create([
            'name' => 'テストユーザーA',
            'email' => 'user1@example.com',
            'admin_status' => 0,
        ]);

        $secondUser = User::factory()->create([
            'name' => 'テストユーザーB',
            'email' => 'user2@example.com',
            'admin_status' => 0,
        ]);

        $firstRecord = $firstUser->attendanceRecords()->create([
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $firstRecord->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $secondRecord = $secondUser->attendanceRecords()->create([
            'date' => '2026-12-02',
            'clock_in' => '08:30:00',
            'clock_out' => '17:30:00',
            'comment' => '早出勤務',
        ]);

        $secondRecord->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:15:00',
        ]);
    }
}
