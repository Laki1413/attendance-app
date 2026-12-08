<?php

namespace Tests\Feature\Admin;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    /**
     * その日になされた全ユーザーの勤怠情報が正確に確認できる。
     */
    public function test_all_users_attendance_records_are_displayed_correctly(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 19:00:00'));

        $admin = User::factory()->create([
            'name' => 'テスト管理者',
            'admin_status' => 1,
        ]);

        $firstUser = User::factory()->create([
            'name' => 'テストユーザーA',
            'admin_status' => 0,
        ]);

        $secondUser = User::factory()->create([
            'name' => 'テストユーザーB',
            'admin_status' => 0,
        ]);

        $thirdUser = User::factory()->create([
            'name' => 'テストユーザーC',
            'admin_status' => 0,
        ]);

        $adminRecord = AttendanceRecord::create([
            'user_id' => $admin->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $adminRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $firstRecord = AttendanceRecord::create([
            'user_id' => $firstUser->id,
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
            'user_id' => $secondUser->id,
            'date' => '2026-12-01',
            'clock_in' => '08:30:00',
            'clock_out' => '17:30:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $secondRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $secondRecord->id,
            'break_in' => '15:00:00',
            'break_out' => '15:15:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $thirdUser->id,
            'date' => '2026-11-30',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-attendance-list');

        $this->assertAttendanceRows($response, [
            [
                'テスト管理者',
                '09:00',
                '18:00',
                '1:00',
                '8:00',
            ],
            [
                'テストユーザーA',
                '09:00',
                '18:00',
                '1:00',
                '8:00',
            ],
            [
                'テストユーザーB',
                '08:30',
                '17:30',
                '1:15',
                '7:45',
            ],
        ]);

        $response->assertDontSee('テストユーザーC');

        $response->assertViewHas('users', function ($users) use ($admin) {
            return $users->contains('id', $admin->id);
        });

        $response->assertViewHas('attendanceRecords', function ($records) use ($adminRecord, $firstRecord, $secondRecord) {
            return $records->pluck('id')->sort()->values()->all() === [
                $adminRecord->id,
                $firstRecord->id,
                $secondRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 勤怠一覧画面に遷移した際に現在の日付が表示される。
     */
    public function test_current_date_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-attendance-list');

        $response->assertSee('2026年12月01日の勤怠');
        $response->assertSee('2026/12/01');

        $response->assertViewHas('date', function ($date) {
            return $date->format('Y-m-d') === '2026-12-01';
        });

        $this->travelBack();
    }

    /**
     * 「前日」を押下した時に前の日の勤怠情報が表示される。
     */
    public function test_previous_day_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 19:00:00'));

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'テストユーザー',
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

        AttendanceBreak::create([
            'attendance_record_id' => $previousRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026/12/01');

        $response->assertSee(
            'href="?date=2026-11-30">前日</a>',
            false
        );

        $response = $this->get(
            '/admin/attendance/list?date=2026-11-30'
        );

        $response->assertStatus(200);
        $response->assertSee('2026年11月30日の勤怠');
        $response->assertSee('2026/11/30');

        $this->assertAttendanceRows($response, [
            [
                'テストユーザー',
                '08:00',
                '17:00',
                '1:00',
                '8:00',
            ],
        ]);

        $response->assertViewHas('attendanceRecords', function ($records) use ($previousRecord) {
            return $records->pluck('id')->all() === [
                $previousRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 「翌日」を押下した時に次の日の勤怠情報が表示される。
     */
    public function test_next_day_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 19:00:00'));

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'テストユーザー',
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
            'date' => '2026-12-02',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $nextRecord->id,
            'break_in' => '13:00:00',
            'break_out' => '14:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/list');

        $response->assertStatus(200);
        $response->assertSee('2026/12/01');

        $response->assertSee(
            'href="?date=2026-12-02">翌日</a>',
            false
        );

        $response = $this->get(
            '/admin/attendance/list?date=2026-12-02'
        );

        $response->assertStatus(200);
        $response->assertSee('2026年12月02日の勤怠');
        $response->assertSee('2026/12/02');

        $this->assertAttendanceRows($response, [
            [
                'テストユーザー',
                '10:00',
                '19:00',
                '1:00',
                '8:00',
            ],
        ]);

        $response->assertViewHas('attendanceRecords', function ($records) use ($nextRecord) {
            return $records->pluck('id')->all() === [
                $nextRecord->id,
            ];
        });

        $this->travelBack();
    }

    /**
     * 勤怠一覧の各行に表示される勤怠情報が期待値と一致することを確認する。
     */
    private function assertAttendanceRows(
        TestResponse $response,
        array $expectedRows
    ): void {
        $document = new DOMDocument;

        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$response->getContent(),
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        $xpath = new DOMXPath($document);

        $rows = $xpath->query(
            '//table[@class="table"]//tr[td]'
        );

        $actualRows = [];

        foreach ($rows as $row) {
            $cells = $xpath->query(
                './td[position() <= 5]/p',
                $row
            );

            $values = [];

            foreach ($cells as $cell) {
                $values[] = trim($cell->textContent);
            }

            $actualRows[] = $values;
        }

        $this->assertEqualsCanonicalizing(
            $expectedRows,
            $actualRows
        );
    }
}
