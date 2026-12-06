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

class AdminStaffTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者ユーザーが全一般ユーザーの氏名と
     * メールアドレスを確認できる。
     */
    public function test_all_general_users_are_displayed(): void
    {
        $admin = User::factory()->create([
            'name' => 'テスト管理者',
            'email' => 'admin@example.com',
            'admin_status' => 1,
        ]);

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

        $thirdUser = User::factory()->create([
            'name' => 'テストユーザーC',
            'email' => 'user3@example.com',
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/staff/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.staff-list');
        $response->assertSee('スタッフ一覧');

        $xpath = $this->createXPath($response);

        $rows = $xpath->query(
            '//table[@class="table"]//tr[td]'
        );

        $actualRows = [];

        foreach ($rows as $row) {
            $actualRows[] = [
                trim($xpath->query('./td[1]/p', $row)->item(0)->textContent),
                trim($xpath->query('./td[2]/p', $row)->item(0)->textContent),
                $xpath->query('./td[3]/a', $row)->item(0)->getAttribute('href'),
            ];
        }

        $this->assertEqualsCanonicalizing([
            [
                'テストユーザーA',
                'user1@example.com',
                url('/admin/attendance/staff/'.$firstUser->id),
            ],
            [
                'テストユーザーB',
                'user2@example.com',
                url('/admin/attendance/staff/'.$secondUser->id),
            ],
            [
                'テストユーザーC',
                'user3@example.com',
                url('/admin/attendance/staff/'.$thirdUser->id),
            ],
        ], $actualRows);

        $response->assertViewHas('users', function ($users) use ($firstUser, $secondUser, $thirdUser) {
            return $users->pluck('id')->sort()->values()->all() === [
                $firstUser->id,
                $secondUser->id,
                $thirdUser->id,
            ];
        });
    }

    /**
     * 選択したユーザーの勤怠情報が正しく表示される。
     */
    public function test_selected_users_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'テストユーザーA',
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'name' => 'テストユーザーB',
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
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '07:15:00',
            'clock_out' => '16:15:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-11-30',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/staff/list');

        $response->assertStatus(200);

        $response->assertSee(
            'href="'.url('/admin/attendance/staff/'.$user->id).'"',
            false
        );

        $response = $this->get(
            '/admin/attendance/staff/'.$user->id
        );

        $response->assertStatus(200);
        $response->assertViewIs('admin.staff-attendance-list');
        $response->assertSee('テストユーザーAさんの勤怠');
        $response->assertSee('2026/12');

        $this->assertAttendanceRow($response, [
            '12/01(火)',
            '09:00',
            '18:00',
            '1:00',
            '8:00',
        ], $firstRecord->id);

        $this->assertAttendanceRow($response, [
            '12/02(水)',
            '08:30',
            '17:30',
            '1:15',
            '7:45',
        ], $secondRecord->id);

        $this->assertAttendanceRow($response, [
            '12/03(木)',
            '',
            '',
            '',
            '',
        ]);

        $response->assertDontSee('07:15');
        $response->assertDontSee('16:15');
        $response->assertDontSee('11/30(月)');

        $response->assertViewHas('user', function ($selectedUser) use ($user) {
            return $selectedUser->id === $user->id;
        });

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($firstRecord, $secondRecord) {
            return $records->count() === 31
                && $records->pluck('id')->filter()->values()->all() === [
                    $firstRecord->id,
                    $secondRecord->id,
                ];
        });

        $xpath = $this->createXPath($response);

        $this->assertSame(
            31,
            $xpath->query('//table[@class="table"]//tr[td]')->length
        );

        $this->travelBack();
    }

    /**
     * 「前月」を押下した時に表示月の前月の情報が表示される。
     */
    public function test_previous_month_attendance_records_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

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

        $url = '/admin/attendance/staff/'.$user->id;

        $response = $this->actingAs($admin)->get($url);

        $response->assertStatus(200);
        $response->assertSee('2026/12');

        $response->assertSee(
            'href="?date=2026-11">前月</a>',
            false
        );

        $response = $this->get($url.'?date=2026-11');

        $response->assertStatus(200);
        $response->assertViewIs('admin.staff-attendance-list');
        $response->assertSee('テストユーザーさんの勤怠');
        $response->assertSee('2026/11');

        $this->assertAttendanceRow($response, [
            '11/30(月)',
            '08:00',
            '17:00',
            '1:00',
            '8:00',
        ], $previousRecord->id);

        $response->assertDontSee('12/01(火)');

        $response->assertViewHas('date', function ($date) {
            return $date->format('Y-m') === '2026-11';
        });

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($previousRecord) {
            return $records->count() === 30
                && $records->pluck('id')->filter()->values()->all() === [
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
            'date' => '2027-01-04',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $nextRecord->id,
            'break_in' => '13:00:00',
            'break_out' => '14:00:00',
        ]);

        $url = '/admin/attendance/staff/'.$user->id;

        $response = $this->actingAs($admin)->get($url);

        $response->assertStatus(200);
        $response->assertSee('2026/12');

        $response->assertSee(
            'href="?date=2027-01">翌月</a>',
            false
        );

        $response = $this->get($url.'?date=2027-01');

        $response->assertStatus(200);
        $response->assertViewIs('admin.staff-attendance-list');
        $response->assertSee('テストユーザーさんの勤怠');
        $response->assertSee('2027/01');

        $this->assertAttendanceRow($response, [
            '01/04(月)',
            '10:00',
            '19:00',
            '1:00',
            '8:00',
        ], $nextRecord->id);

        $response->assertDontSee('12/01(火)');

        $response->assertViewHas('date', function ($date) {
            return $date->format('Y-m') === '2027-01';
        });

        $response->assertViewHas('formattedAttendanceRecords', function ($records) use ($nextRecord) {
            return $records->count() === 31
                && $records->pluck('id')->filter()->values()->all() === [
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

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'テストユーザー',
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

        AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-02',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/staff/'.$user->id);

        $response->assertStatus(200);

        $this->assertAttendanceRow($response, [
            '12/01(火)',
            '09:00',
            '18:00',
            '1:00',
            '8:00',
        ], $firstRecord->id);

        $response = $this->get(
            '/admin/attendance/'.$firstRecord->id
        );

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('勤怠詳細');

        $response->assertViewHas('user', function ($selectedUser) use ($user) {
            return $selectedUser->id === $user->id;
        });

        $response->assertViewHas('attendanceRecord', function ($data) use ($firstRecord) {
            return $data['id'] === $firstRecord->id
                && $data['year'] === '2026年'
                && $data['date'] === '12月1日'
                && $data['clock_in'] === '09:00'
                && $data['clock_out'] === '18:00';
        });

        $this->travelBack();
    }

    /**
     * レスポンスのHTMLからDOMXPathを生成する。
     */
    private function createXPath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;

        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$response->getContent(),
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        return new DOMXPath($document);
    }

    /**
     * 指定した日付の勤怠情報と詳細リンクが
     * 期待値と一致することを確認する。
     */
    private function assertAttendanceRow(
        TestResponse $response,
        array $expectedValues,
        ?int $attendanceRecordId = null
    ): void {
        $xpath = $this->createXPath($response);

        $rows = $xpath->query(
            '//table[@class="table"]//tr[td[1]/p="'.$expectedValues[0].'"]'
        );

        $this->assertSame(1, $rows->length);

        $row = $rows->item(0);

        $cells = $xpath->query(
            './td[position() <= 5]/p',
            $row
        );

        $actualValues = [];

        foreach ($cells as $cell) {
            $actualValues[] = trim($cell->textContent);
        }

        $this->assertSame($expectedValues, $actualValues);

        $links = $xpath->query('./td[6]/a', $row);

        if ($attendanceRecordId === null) {
            $this->assertSame(0, $links->length);

            return;
        }

        $this->assertSame(1, $links->length);

        $this->assertSame(
            '詳細',
            trim($links->item(0)->textContent)
        );

        $this->assertSame(
            url('/admin/attendance/'.$attendanceRecordId),
            $links->item(0)->getAttribute('href')
        );
    }
}
