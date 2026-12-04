<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠詳細画面の「名前」がログインユーザーの氏名になっている。
     */
    public function test_logged_in_user_name_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'name' => 'テストユーザー',
            'admin_status' => 0,
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertStatus(200);
        $response->assertViewIs('user.user-detail');

        $response->assertSee(
            'name="name" value="テストユーザー"',
            false
        );

        $response->assertViewHas('user', function ($viewUser) use ($user) {
            return $viewUser->id === $user->id
                && $viewUser->name === $user->name;
        });

        $this->travelBack();
    }

    /**
     * 勤怠詳細画面の「日付」が選択した日付になっている。
     */
    public function test_selected_attendance_date_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertStatus(200);

        $response->assertSee('value="2026年"', false);
        $response->assertSee('name="new_date" value="12月1日"', false);

        $response->assertViewHas('data', function ($data) {
            return $data['year'] === '2026年'
                && $data['date'] === '12月1日';
        });

        $this->travelBack();
    }

    /**
     * 「出勤・退勤」にて記されている時間がログインユーザーの打刻と一致している。
     */
    public function test_clock_in_and_clock_out_times_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertStatus(200);

        $response->assertSee(
            'name="new_clock_in" value="09:00"',
            false
        );

        $response->assertSee(
            'name="new_clock_out" value="18:00"',
            false
        );

        $response->assertViewHas('data', function ($data) {
            return $data['clock_in'] === '09:00'
                && $data['clock_out'] === '18:00';
        });

        $this->travelBack();
    }

    /**
     * 「休憩」にて記されている時間がログインユーザーの打刻と一致している。
     */
    public function test_break_times_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '15:00:00',
            'break_out' => '15:15:00',
        ]);

        $response = $this->actingAs($user)
            ->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertStatus(200);

        $response->assertSee(
            'name="new_break_in[0]" value="12:00"',
            false
        );

        $response->assertSee(
            'name="new_break_out[0]" value="13:00"',
            false
        );

        $response->assertSee(
            'name="new_break_in[1]" value="15:00"',
            false
        );

        $response->assertSee(
            'name="new_break_out[1]" value="15:15"',
            false
        );

        $response->assertViewHas('data', function ($data) {
            return $data['breaks'] === [
                [
                    'break_in' => '12:00',
                    'break_out' => '13:00',
                ],
                [
                    'break_in' => '15:00',
                    'break_out' => '15:15',
                ],
            ];
        });

        $this->travelBack();
    }
}
