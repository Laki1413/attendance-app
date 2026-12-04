<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreakTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 休憩ボタンが正しく機能する。
     */
    public function test_break_in_button_works_correctly(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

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
        $response->assertSee('value="break_in"', false);

        $response = $this->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => null,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'attendance_status' => '休憩中',
        ]);

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('休憩中');

        $this->travelBack();
    }

    /**
     * 休憩は一日に何回でもできる。
     */
    public function test_break_in_can_be_performed_multiple_times_per_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $this->travelTo(Carbon::parse('2026-12-01 13:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response->assertRedirect('/attendance');

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('出勤中');
        $response->assertSee('value="break_in"', false);

        $this->travelBack();
    }

    /**
     * 休憩戻ボタンが正しく機能する。
     */
    public function test_break_out_button_works_correctly(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('value="break_out"', false);

        $this->travelTo(Carbon::parse('2026-12-01 13:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response->assertRedirect('/attendance');

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'attendance_status' => '出勤中',
        ]);

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('出勤中');

        $this->travelBack();
    }

    /**
     * 休憩戻は一日に何回でもできる。
     */
    public function test_break_out_can_be_performed_multiple_times_per_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $this->travelTo(Carbon::parse('2026-12-01 13:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response->assertRedirect('/attendance');

        $this->travelTo(Carbon::parse('2026-12-01 15:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $response = $this->get('/attendance');

        $response->assertStatus(200);
        $response->assertSee('休憩中');
        $response->assertSee('value="break_out"', false);

        $this->assertDatabaseCount('attendance_breaks', 2);

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '15:00:00',
            'break_out' => null,
        ]);

        $this->travelBack();
    }

    /**
     * 休憩時刻が勤怠一覧画面で確認できる。
     */
    public function test_break_time_is_displayed_in_attendance_list(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '出勤中',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->post('/attendance', [
            'action' => 'break_in',
        ]);

        $response->assertRedirect('/attendance');

        $this->travelTo(Carbon::parse('2026-12-01 13:00:00'));

        $response = $this->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response->assertRedirect('/attendance');

        $response = $this->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('12/01(火)');
        $response->assertSee('>1:00</p>', false);

        $response->assertViewHas('formattedAttendanceRecords', function ($records) {
            return $records->contains(function ($record) {
                return $record['date'] === '12/01(火)'
                    && $record['total_break_time'] === '01:00:00';
            });
        });

        $this->travelBack();
    }
}
