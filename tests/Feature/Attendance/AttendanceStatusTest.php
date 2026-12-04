<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceStatusTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤務外の場合、ステータスが「勤務外」と表示される。
     */
    public function test_off_duty_status_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:30:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '勤務外',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('勤務外');

        $this->travelBack();
    }

    /**
     * 出勤中の場合、ステータスが「出勤中」と表示される。
     */
    public function test_working_status_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('出勤中');

        $this->travelBack();
    }

    /**
     * 休憩中の場合、ステータスが「休憩中」と表示される。
     */
    public function test_on_break_status_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:30:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '休憩中',
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('休憩中');

        $this->travelBack();
    }

    /**
     * 退勤済の場合、ステータスが「退勤済」と表示される。
     */
    public function test_clocked_out_status_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 18:30:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '退勤済',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('退勤済');

        $this->travelBack();
    }
}
