<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClockOutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 退勤ボタンが正しく機能する。
     */
    public function test_clock_out_button_works_correctly(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 18:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('value="clock_out"', false);

        $response = $this->post('/attendance', [
            'action' => 'clock_out',
        ]);

        $response->assertRedirect('/attendance');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'attendance_status' => '退勤済',
        ]);

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('退勤済');
        $response->assertSee('お疲れ様でした。');

        $this->travelBack();
    }

    /**
     * 退勤時刻が勤怠一覧画面で確認できる。
     */
    public function test_clock_out_time_is_displayed_in_attendance_list(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '勤務外',
        ]);

        $response = $this->actingAs($user)->post('/attendance', [
            'action' => 'clock_in',
        ]);

        $response->assertRedirect('/attendance');

        $this->travelTo(Carbon::parse('2026-12-01 18:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'clock_out',
        ]);

        $response->assertRedirect('/attendance');

        $response = $this->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('12/01(火)');
        $response->assertSee('18:00');

        $response->assertViewHas('formattedAttendanceRecords', function ($records) {
            return $records->contains(function ($record) {
                return $record['date'] === '12/01(火)'
                    && $record['clock_out'] === '18:00';
            });
        });

        $this->travelBack();
    }
}
