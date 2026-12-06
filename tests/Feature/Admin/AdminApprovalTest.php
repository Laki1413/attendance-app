<?php

namespace Tests\Feature\Admin;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\User;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminApprovalTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 承認待ちの修正申請が全て表示されている。
     */
    public function test_all_pending_requests_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $admin = User::factory()->create([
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

        $firstRecord = $this->createAttendanceRecord(
            $firstUser,
            '2026-12-01'
        );

        $secondRecord = $this->createAttendanceRecord(
            $secondUser,
            '2026-12-01'
        );

        $approvedRecord = $this->createAttendanceRecord(
            $firstUser,
            '2026-12-02'
        );

        $firstApplication = $this->createAttendanceRequest(
            $firstRecord,
            'Aの承認待ち申請'
        );

        $secondApplication = $this->createAttendanceRequest(
            $secondRecord,
            'Bの承認待ち申請'
        );

        $approvedApplication = $this->createAttendanceRequest(
            $approvedRecord,
            'Aの承認済み申請',
            '承認済み'
        );

        $response = $this->actingAs($admin)
            ->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-application-list');

        $this->assertApplicationRows($response, 'content1', [
            [
                '承認待ち',
                'テストユーザーA',
                '2026/12/01',
                'Aの承認待ち申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$firstApplication->id),
            ],
            [
                '承認待ち',
                'テストユーザーB',
                '2026/12/01',
                'Bの承認待ち申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$secondApplication->id),
            ],
        ]);

        $this->assertApplicationRows($response, 'content2', [
            [
                '承認済み',
                'テストユーザーA',
                '2026/12/02',
                'Aの承認済み申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$approvedApplication->id),
            ],
        ]);

        $this->travelBack();
    }

    /**
     * 承認済みの修正申請が全て表示されている。
     */
    public function test_all_approved_requests_are_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $admin = User::factory()->create([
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

        $firstRecord = $this->createAttendanceRecord(
            $firstUser,
            '2026-12-02'
        );

        $secondRecord = $this->createAttendanceRecord(
            $secondUser,
            '2026-12-02'
        );

        $pendingRecord = $this->createAttendanceRecord(
            $firstUser,
            '2026-12-01'
        );

        $firstApplication = $this->createAttendanceRequest(
            $firstRecord,
            'Aの承認済み申請',
            '承認済み'
        );

        $secondApplication = $this->createAttendanceRequest(
            $secondRecord,
            'Bの承認済み申請',
            '承認済み'
        );

        $pendingApplication = $this->createAttendanceRequest(
            $pendingRecord,
            'Aの承認待ち申請'
        );

        $response = $this->actingAs($admin)
            ->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-application-list');

        $this->assertApplicationRows($response, 'content2', [
            [
                '承認済み',
                'テストユーザーA',
                '2026/12/02',
                'Aの承認済み申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$firstApplication->id),
            ],
            [
                '承認済み',
                'テストユーザーB',
                '2026/12/02',
                'Bの承認済み申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$secondApplication->id),
            ],
        ]);

        $this->assertApplicationRows($response, 'content1', [
            [
                '承認待ち',
                'テストユーザーA',
                '2026/12/01',
                'Aの承認待ち申請',
                '2026/12/04',
                url('/stamp_correction_request/approve/'.$pendingApplication->id),
            ],
        ]);

        $this->travelBack();
    }

    /**
     * 修正申請の詳細内容が正しく表示されている。
     */
    public function test_attendance_request_details_are_displayed(): void
    {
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

        $attendanceRecord = $this->createAttendanceRecord($user);

        $attendanceBreak = $attendanceRecord
            ->attendanceBreaks()
            ->firstOrFail();

        $application = $this->createAttendanceRequest(
            $attendanceRecord,
            '打刻時刻の修正申請'
        );

        $application->attendanceRequestBreaks()->create([
            'attendance_break_id' => $attendanceBreak->id,
            'break_in' => '12:15:00',
            'break_out' => '13:15:00',
        ]);

        $application->attendanceRequestBreaks()->create([
            'attendance_break_id' => null,
            'break_in' => '16:00:00',
            'break_out' => '16:15:00',
        ]);

        $otherRecord = $this->createAttendanceRecord($otherUser);

        $this->createAttendanceRequest(
            $otherRecord,
            '別ユーザーの修正申請'
        );

        $response = $this->actingAs($admin)
            ->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-application-detail');
        $response->assertSee('勤怠詳細');

        $xpath = $this->createXPath($response);

        $inputs = $xpath->query(
            '//form[@class="applied-form"]//input[@type="text"]'
        );

        $actualValues = [];

        foreach ($inputs as $input) {
            $actualValues[] = $input->getAttribute('value');
        }

        $this->assertSame([
            'テストユーザーA',
            '2026年',
            '12月1日',
            '08:30',
            '18:30',
            '12:15',
            '13:15',
            '16:00',
            '16:15',
            '',
            '',
        ], $actualValues);

        $commentNodes = $xpath->query(
            '//textarea[@name="comment"]'
        );

        $this->assertSame(1, $commentNodes->length);

        $this->assertSame(
            '打刻時刻の修正申請',
            trim($commentNodes->item(0)->textContent)
        );

        $response->assertDontSee('テストユーザーB');
        $response->assertDontSee('別ユーザーの修正申請');

        $response->assertViewHas('user', function ($selectedUser) use ($user) {
            return $selectedUser->id === $user->id;
        });

        $response->assertViewHas('application', function ($data) use ($application) {
            return $data->id === $application->id
                && $data->new_date->format('Y-m-d') === '2026-12-01'
                && $data->new_clock_in === '08:30'
                && $data->new_clock_out === '18:30'
                && $data->comment === '打刻時刻の修正申請'
                && $data->approval_status === '承認待ち'
                && $data->proposalBreaks->count() === 2;
        });
    }

    /**
     * 修正申請の承認処理が正しく行われ、
     * 勤怠情報が更新される。
     */
    public function test_attendance_request_can_be_approved(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'テストユーザー',
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $firstBreak = $attendanceRecord
            ->attendanceBreaks()
            ->firstOrFail();

        $secondBreak = AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '15:00:00',
            'break_out' => '15:15:00',
        ]);

        $application = $this->createAttendanceRequest(
            $attendanceRecord,
            '打刻時刻の修正申請'
        );

        $application->attendanceRequestBreaks()->create([
            'attendance_break_id' => $firstBreak->id,
            'break_in' => '12:15:00',
            'break_out' => '13:15:00',
        ]);

        $application->attendanceRequestBreaks()->create([
            'attendance_break_id' => null,
            'break_in' => '16:00:00',
            'break_out' => '16:15:00',
        ]);

        $url = '/stamp_correction_request/approve/'.$application->id;

        $response = $this->actingAs($admin)->get($url);

        $response->assertStatus(200);

        $xpath = $this->createXPath($response);

        $forms = $xpath->query(
            '//form[@class="applied-form"]'
        );

        $this->assertSame(1, $forms->length);

        $this->assertSame(
            url($url),
            $forms->item(0)->getAttribute('action')
        );

        $this->assertSame(
            'post',
            strtolower($forms->item(0)->getAttribute('method'))
        );

        $buttons = $xpath->query(
            '//button[@class="applied-form__button--submit"]'
        );

        $this->assertSame(1, $buttons->length);

        $this->assertSame(
            '承認',
            trim($buttons->item(0)->textContent)
        );

        $response = $this->post($url);

        $response->assertRedirect(
            '/stamp_correction_request/list'
        );

        $this->assertDatabaseHas('attendance_requests', [
            'id' => $application->id,
            'attendance_record_id' => $attendanceRecord->id,
            'approval_status' => '承認済み',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $user->id,
            'date' => '2026-12-01',
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻時刻の修正申請',
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'id' => $firstBreak->id,
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:15:00',
            'break_out' => '13:15:00',
        ]);

        $this->assertDatabaseMissing('attendance_breaks', [
            'id' => $secondBreak->id,
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '16:00:00',
            'break_out' => '16:15:00',
        ]);

        $this->assertSame(
            2,
            $attendanceRecord->attendanceBreaks()->count()
        );

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('attendance_requests', 1);
        $this->assertDatabaseCount('attendance_request_breaks', 2);

        $response = $this->get('/stamp_correction_request/list');

        $response->assertStatus(200);

        $this->assertApplicationRows(
            $response,
            'content1',
            []
        );

        $this->assertApplicationRows($response, 'content2', [
            [
                '承認済み',
                'テストユーザー',
                '2026/12/01',
                '打刻時刻の修正申請',
                '2026/12/04',
                url($url),
            ],
        ]);

        $response = $this->get($url);

        $response->assertStatus(200);
        $response->assertSee('承認済み');

        $xpath = $this->createXPath($response);

        $this->assertSame(
            0,
            $xpath->query(
                '//button[@class="applied-form__button--submit"]'
            )->length
        );

        $this->travelBack();
    }

    /**
     * テスト用の勤怠レコードと休憩情報を作成する。
     */
    private function createAttendanceRecord(
        User $user,
        string $date = '2026-12-01'
    ): AttendanceRecord {
        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => $date,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        return $attendanceRecord;
    }

    /**
     * 指定された承認状況の修正申請を作成する。
     */
    private function createAttendanceRequest(
        AttendanceRecord $attendanceRecord,
        string $comment,
        string $status = '承認待ち'
    ): AttendanceRequest {
        return $attendanceRecord->attendanceRequests()->create([
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => $comment,
            'approval_status' => $status,
        ]);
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
     * 指定したタブ内の申請情報が期待値と一致することを確認する。
     */
    private function assertApplicationRows(
        TestResponse $response,
        string $tabId,
        array $expectedRows
    ): void {
        $xpath = $this->createXPath($response);

        $tabs = $xpath->query(
            '//*[@id="'.$tabId.'"]'
        );

        $this->assertSame(1, $tabs->length);

        $rows = $xpath->query(
            '//*[@id="'.$tabId.'"]//tr[td]'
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

            $links = $xpath->query('./td[6]/a', $row);

            $this->assertSame(1, $links->length);

            $this->assertSame(
                '詳細',
                trim($links->item(0)->textContent)
            );

            $values[] = $links->item(0)->getAttribute('href');

            $actualRows[] = $values;
        }

        $this->assertEqualsCanonicalizing(
            $expectedRows,
            $actualRows
        );
    }
}
