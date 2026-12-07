<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 未認証ユーザーが勤怠レポートにアクセスできないことを確認する。
     */
    public function test_guests_cannot_access_attendance_report(): void
    {
        $this->assertGuest();

        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    /**
     * 認証ユーザーの勤怠統計情報が正しく計算されることを確認する。
     */
    public function test_attendance_report_statistics_are_calculated_correctly(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        // 集計期間の開始日の勤怠
        $this->createAttendanceRecord(
            $user,
            '2026-07-01',
            '09:00:00',
            '18:00:00'
        );

        // 前月の遅刻・長時間勤務
        $this->createAttendanceRecord(
            $user,
            '2026-11-10',
            '10:00:00',
            '22:00:00'
        );

        // 当月の通常勤務
        $this->createAttendanceRecord(
            $user,
            '2026-12-01',
            '09:00:00',
            '18:00:00'
        );

        // 当月の遅刻
        $this->createAttendanceRecord(
            $user,
            '2026-12-02',
            '09:30:00',
            '18:30:00'
        );

        // 当月の早退
        $this->createAttendanceRecord(
            $user,
            '2026-12-03',
            '09:00:00',
            '17:00:00'
        );

        // 当月の長時間勤務
        $this->createAttendanceRecord(
            $user,
            '2026-12-04',
            '09:00:00',
            '21:00:00'
        );

        // 集計期間より前の勤怠
        $this->createAttendanceRecord(
            $user,
            '2026-06-30',
            '09:00:00',
            '18:00:00'
        );

        // 集計期間より後の勤怠
        $this->createAttendanceRecord(
            $user,
            '2027-01-01',
            '09:00:00',
            '18:00:00'
        );

        // 退勤前の勤怠
        $this->createAttendanceRecord(
            $user,
            '2026-12-07',
            '09:00:00',
            null
        );

        // 他ユーザーの勤怠
        $this->createAttendanceRecord(
            $otherUser,
            '2026-12-01',
            '10:00:00',
            '22:00:00'
        );

        $response = $this->actingAs($user)
            ->get('/attendance/report');

        $response->assertOk();
        $response->assertViewIs('reports.index');

        // 基本サマリーの確認
        $response->assertViewHas('summary', [
            'total_work_minutes' => 3180,
            'total_overtime_minutes' => 360,
            'avg_work_minutes' => 530,
        ]);

        // 月別推移の確認
        $response->assertViewHas('monthlyTrend', [
            '2026-07' => [
                'month' => '2026-07',
                'work_minutes' => 480,
                'overtime_minutes' => 0,
            ],
            '2026-08' => [
                'month' => '2026-08',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-09' => [
                'month' => '2026-09',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-10' => [
                'month' => '2026-10',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-11' => [
                'month' => '2026-11',
                'work_minutes' => 660,
                'overtime_minutes' => 180,
            ],
            '2026-12' => [
                'month' => '2026-12',
                'work_minutes' => 2040,
                'overtime_minutes' => 180,
            ],
        ]);

        // 当月の異常検知の確認
        $response->assertViewHas('anomalies', [
            'late_count' => 1,
            'early_leave_count' => 1,
            'long_work_count' => 1,
        ]);

        // 画面表示の確認
        $response->assertSee('マイ勤怠レポート');
        $response->assertSee('53h 0m');
        $response->assertSee('6h 0m');
        $response->assertSee('8h 50m');
        $response->assertSee('34h 0m');

        $this->travelBack();
    }

    /**
     * 勤怠記録がないユーザーでも安全にレポートが表示されることを確認する。
     */
    public function test_attendance_report_handles_no_records(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        // 他ユーザーには勤怠記録が存在する状態を作成
        $this->createAttendanceRecord(
            $otherUser,
            '2026-12-01',
            '09:00:00',
            '18:00:00'
        );

        $this->assertDatabaseMissing('attendance_records', [
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/report');

        $response->assertOk();
        $response->assertViewIs('reports.index');

        // 基本サマリーがすべて0であることを確認
        $response->assertViewHas('summary', [
            'total_work_minutes' => 0,
            'total_overtime_minutes' => 0,
            'avg_work_minutes' => 0,
        ]);

        // 6か月分の月別推移がすべて0であることを確認
        $response->assertViewHas('monthlyTrend', [
            '2026-07' => [
                'month' => '2026-07',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-08' => [
                'month' => '2026-08',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-09' => [
                'month' => '2026-09',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-10' => [
                'month' => '2026-10',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-11' => [
                'month' => '2026-11',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
            '2026-12' => [
                'month' => '2026-12',
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ],
        ]);

        // 異常検知がすべて0であることを確認
        $response->assertViewHas('anomalies', [
            'late_count' => 0,
            'early_leave_count' => 0,
            'long_work_count' => 0,
        ]);

        // 画面表示の確認
        $response->assertSee('マイ勤怠レポート');
        $response->assertSee('0h 0m');
        $response->assertSee('0 回');
        $response->assertSee('0 日');

        $this->travelBack();
    }

    /**
     * テスト用の勤怠情報と休憩情報を作成する。
     */
    private function createAttendanceRecord(
        User $user,
        string $date,
        string $clockIn,
        ?string $clockOut
    ): AttendanceRecord {
        $attendanceRecord = $user->attendanceRecords()->create([
            'date' => $date,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'comment' => 'テスト勤務',
        ]);

        if ($clockOut !== null) {
            $attendanceRecord->attendanceBreaks()->create([
                'break_in' => '12:00:00',
                'break_out' => '13:00:00',
            ]);
        }

        return $attendanceRecord;
    }
}
