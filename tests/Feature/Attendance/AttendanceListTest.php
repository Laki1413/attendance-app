<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 自分が行った勤怠情報が全て表示されている。
     */
    public function test_all_own_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        $firstRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $firstRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $secondRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-02',
            'clock_in' => '09:30:00',
            'clock_out' => '18:30:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $secondRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '12:45:00',
        ]);

        $thirdRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-03',
            'clock_in' => '08:30:00',
            'clock_out' => '17:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $thirdRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '12:30:00',
        ]);

        $otherRecord = AttendanceRecord::create([
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '07:15:00',
            'clock_out' => '16:15:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertViewIs('user.user-attendance-list');

        $response->assertSeeInOrder([
            '12/01(火)',
            '09:00',
            '18:00',
            '>1:00</p>',
            '>8:00</p>',
            '12/02(水)',
            '09:30',
            '18:30',
            '>0:45</p>',
            '>8:15</p>',
            '12/03(木)',
            '08:30',
            '17:00',
            '>0:30</p>',
            '>8:00</p>',
        ], false);

        $response->assertDontSee('07:15');
        $response->assertDontSee('16:15');

        $response->assertDontSee(
            url('/attendance/detail/'.$otherRecord->id)
        );

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($firstRecord, $secondRecord, $thirdRecord) {
            $recordIds = $records->pluck('id')->filter()->values()->all();

            return $recordIds === [
                $firstRecord->id,
                $secondRecord->id,
                $thirdRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 勤怠一覧画面に遷移した際に現在の月が表示される。
     */
    public function test_current_month_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026/12');

        $response->assertViewHas('date', function ($date) {
            return $date->format('Y-m') === '2026-12';
        });

        $this->travelBack();
    }

    /**
     * 「前月」を押下した時に表示月の前月の情報が表示される。
     */
    public function test_previous_month_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $previousRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-11-30',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026/12');
        $response->assertSee('href="?date=2026-11"', false);

        $response = $this->get('/attendance/list?date=2026-11');

        $response->assertStatus(200);
        $response->assertSee('2026/11');

        $response->assertSeeInOrder([
            '11/30(月)',
            '08:00',
            '17:00',
        ]);

        $response->assertDontSee('12/01(火)');

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($previousRecord) {
            return $records->pluck('id')->filter()->values()->all() === [
                $previousRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 「翌月」を押下した時に表示月の翌月の情報が表示される。
     */
    public function test_next_month_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $nextRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2027-01-04',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026/12');
        $response->assertSee('href="?date=2027-01"', false);

        $response = $this->get('/attendance/list?date=2027-01');

        $response->assertStatus(200);
        $response->assertSee('2027/01');

        $response->assertSeeInOrder([
            '01/04(月)',
            '10:00',
            '19:00',
        ]);

        $response->assertDontSee('12/01(火)');

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($nextRecord) {
            return $records->pluck('id')->filter()->values()->all() === [
                $nextRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 「詳細」を押下すると、その日の勤怠詳細画面に遷移する。
     */
    public function test_attendance_detail_page_can_be_accessed(): void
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

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('詳細');

        $response->assertSee(
            'href="'.url('/attendance/detail/'.$attendanceRecord->id).'"',
            false
        );

        $response = $this->get('/attendance/detail/'.$attendanceRecord->id);

        $response->assertStatus(200);
        $response->assertViewIs('user.user-detail');

        $response->assertViewHas('data', function ($data) use ($attendanceRecord) {
            return $data['id'] === $attendanceRecord->id;
        });

        $this->travelBack();
    }
}
