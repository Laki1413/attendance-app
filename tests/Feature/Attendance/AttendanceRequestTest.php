<?php

namespace Tests\Feature\Attendance;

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

class AttendanceRequestTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 出勤時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_clock_in_after_clock_out_is_invalid(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/attendance/detail/'.$attendanceRecord->id;

        $response = $this->actingAs($user)
            ->from($url)
            ->post($url, $this->correctionData([
                'new_clock_in' => '19:00',
            ]));

        $response->assertRedirect($url);

        $response->assertSessionHasErrors([
            'new_clock_in' => '出勤時間もしくは退勤時間が不適切な値です',
        ]);

        $this->get($url)
            ->assertStatus(200)
            ->assertSee('出勤時間もしくは退勤時間が不適切な値です');

        $this->assertDatabaseCount('attendance_requests', 0);
    }

    /**
     * 休憩開始時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_break_in_after_clock_out_is_invalid(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/attendance/detail/'.$attendanceRecord->id;

        $response = $this->actingAs($user)
            ->from($url)
            ->post($url, $this->correctionData([
                'new_break_in' => ['19:00'],
                'new_break_out' => ['20:00'],
            ]));

        $response->assertRedirect($url);

        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
        ]);

        $this->get($url)
            ->assertStatus(200)
            ->assertSee('休憩時間が不適切な値です');

        $this->assertDatabaseCount('attendance_requests', 0);
    }

    /**
     * 休憩終了時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_break_out_after_clock_out_is_invalid(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/attendance/detail/'.$attendanceRecord->id;

        $response = $this->actingAs($user)
            ->from($url)
            ->post($url, $this->correctionData([
                'new_break_out' => ['19:00'],
            ]));

        $response->assertRedirect($url);

        $response->assertSessionHasErrors([
            'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
        ]);

        $this->get($url)
            ->assertStatus(200)
            ->assertSee('休憩時間もしくは退勤時間が不適切な値です');

        $this->assertDatabaseCount('attendance_requests', 0);
    }

    /**
     * 備考欄が未入力の場合のエラーメッセージが表示される。
     */
    public function test_comment_is_required(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/attendance/detail/'.$attendanceRecord->id;

        $response = $this->actingAs($user)
            ->from($url)
            ->post($url, $this->correctionData([
                'comment' => '',
            ]));

        $response->assertRedirect($url);

        $response->assertSessionHasErrors([
            'comment' => '備考を記入してください',
        ]);

        $this->get($url)
            ->assertStatus(200)
            ->assertSee('備考を記入してください');

        $this->assertDatabaseCount('attendance_requests', 0);
    }

    /**
     * 修正申請が実行され、管理者の承認画面と
     * 申請一覧画面に表示される。
     */
    public function test_attendance_correction_request_can_be_submitted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-04 09:00:00'));

        $user = User::factory()->create([
            'name' => 'テストユーザー',
            'admin_status' => 0,
        ]);

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $attendanceBreak = $attendanceRecord
            ->attendanceBreaks()
            ->firstOrFail();

        $application = $this->submitCorrection(
            $user,
            $attendanceRecord,
            [
                'new_clock_in' => '08:30',
                'new_clock_out' => '18:30',
                'new_break_in' => ['12:15'],
                'new_break_out' => ['13:15'],
                'comment' => '打刻時刻の修正申請',
            ]
        );

        $this->assertDatabaseHas('attendance_requests', [
            'id' => $application->id,
            'attendance_record_id' => $attendanceRecord->id,
            'clock_in' => '08:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻時刻の修正申請',
            'approval_status' => '承認待ち',
        ]);

        $this->assertDatabaseHas('attendance_request_breaks', [
            'attendance_request_id' => $application->id,
            'attendance_break_id' => $attendanceBreak->id,
            'break_in' => '12:15:00',
            'break_out' => '13:15:00',
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'id' => $attendanceBreak->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($admin)
            ->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-application-list');

        $this->assertApplicationTab(
            $response,
            'content1',
            ['打刻時刻の修正申請']
        );

        $response->assertSee('テストユーザー');
        $response->assertSee('2026/12/01');

        $response->assertSee(
            'href="'.url('/stamp_correction_request/approve/'.$application->id).'"',
            false
        );

        $response = $this->get(
            '/stamp_correction_request/approve/'.$application->id
        );

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-application-detail');
        $response->assertSee('テストユーザー');
        $response->assertSee('打刻時刻の修正申請');

        $response->assertViewHas('application', function ($viewApplication) use ($application) {
            return $viewApplication->id === $application->id
                && $viewApplication->new_clock_in === '08:30'
                && $viewApplication->new_clock_out === '18:30'
                && $viewApplication->approval_status === '承認待ち';
        });

        $this->travelBack();
    }

    /**
     * 「承認待ち」にログインユーザーが行った申請が
     * 全て表示されている。
     */
    public function test_all_own_pending_requests_are_displayed(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        $firstRecord = $this->createAttendanceRecord(
            $user,
            '2026-12-01'
        );

        $secondRecord = $this->createAttendanceRecord(
            $user,
            '2026-12-02'
        );

        $otherRecord = $this->createAttendanceRecord(
            $otherUser,
            '2026-12-01'
        );

        $firstApplication = $this->submitCorrection(
            $user,
            $firstRecord,
            ['comment' => '本人の承認待ち申請A']
        );

        $secondApplication = $this->submitCorrection(
            $user,
            $secondRecord,
            ['comment' => '本人の承認待ち申請B']
        );

        $this->submitCorrection(
            $otherUser,
            $otherRecord,
            ['comment' => '他ユーザーの承認待ち申請']
        );

        $response = $this->actingAs($user)
            ->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertViewIs('user.user-application-list');

        $this->assertApplicationTab(
            $response,
            'content1',
            [
                '本人の承認待ち申請A',
                '本人の承認待ち申請B',
            ]
        );

        $response->assertDontSee('他ユーザーの承認待ち申請');

        $response->assertViewHas('formattedApplications', function ($applications) use ($firstApplication, $secondApplication) {
            return $applications
                ->where('approval_status', '承認待ち')
                ->pluck('id')
                ->sort()
                ->values()
                ->all() === [
                    $firstApplication->id,
                    $secondApplication->id,
                ];
        });
    }

    /**
     * 「承認済み」に管理者が承認した修正申請が
     * 全て表示されている。
     */
    public function test_all_own_approved_requests_are_displayed(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);

        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $firstRecord = $this->createAttendanceRecord(
            $user,
            '2026-12-01'
        );

        $secondRecord = $this->createAttendanceRecord(
            $user,
            '2026-12-02'
        );

        $pendingRecord = $this->createAttendanceRecord(
            $user,
            '2026-12-03'
        );

        $otherRecord = $this->createAttendanceRecord(
            $otherUser,
            '2026-12-01'
        );

        $firstApplication = $this->submitCorrection(
            $user,
            $firstRecord,
            ['comment' => '本人の承認済み申請A']
        );

        $secondApplication = $this->submitCorrection(
            $user,
            $secondRecord,
            ['comment' => '本人の承認済み申請B']
        );

        $this->submitCorrection(
            $user,
            $pendingRecord,
            ['comment' => '本人の承認待ち申請']
        );

        $otherApplication = $this->submitCorrection(
            $otherUser,
            $otherRecord,
            ['comment' => '他ユーザーの承認済み申請']
        );

        $this->actingAs($admin);

        foreach ([
            $firstApplication,
            $secondApplication,
            $otherApplication,
        ] as $application) {
            $this->post(
                '/stamp_correction_request/approve/'.$application->id
            )->assertRedirect('/stamp_correction_request/list');

            $this->assertDatabaseHas('attendance_requests', [
                'id' => $application->id,
                'approval_status' => '承認済み',
            ]);
        }

        $response = $this->actingAs($user)
            ->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertViewIs('user.user-application-list');

        $this->assertApplicationTab(
            $response,
            'content2',
            [
                '本人の承認済み申請A',
                '本人の承認済み申請B',
            ]
        );

        $this->assertApplicationTab(
            $response,
            'content1',
            ['本人の承認待ち申請']
        );

        $response->assertDontSee('他ユーザーの承認済み申請');

        $response->assertViewHas('formattedApplications', function ($applications) use ($firstApplication, $secondApplication) {
            return $applications
                ->where('approval_status', '承認済み')
                ->pluck('id')
                ->sort()
                ->values()
                ->all() === [
                    $firstApplication->id,
                    $secondApplication->id,
                ];
        });
    }

    /**
     * 各申請の「詳細」を押下すると勤怠詳細画面に遷移する。
     */
    public function test_request_detail_page_can_be_accessed(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $application = $this->submitCorrection(
            $user,
            $attendanceRecord,
            [
                'new_clock_in' => '08:30',
                'new_clock_out' => '18:30',
                'comment' => '詳細画面確認用の申請',
            ]
        );

        $response = $this->get('/stamp_correction_request/list');

        $response->assertStatus(200);
        $response->assertSee('詳細');

        $response->assertSee(
            'href="'.url('/application/'.$application->id).'"',
            false
        );

        $response = $this->get('/application/'.$application->id);

        $response->assertStatus(200);
        $response->assertViewIs('user.user-detail');

        $response->assertSee('詳細画面確認用の申請');
        $response->assertSee('value="08:30"', false);
        $response->assertSee('value="18:30"', false);
        $response->assertSee('承認待ちのため修正はできません。');

        $response->assertViewHas('data', function ($data) use ($application, $attendanceRecord) {
            return $data['id'] === $attendanceRecord->id
                && $data['application']->id === $application->id;
        });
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
        ]);

        AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        return $attendanceRecord;
    }

    /**
     * 正常な修正申請データを作成し、指定された項目を上書きする。
     */
    private function correctionData(array $overrides = []): array
    {
        return array_replace([
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '打刻時刻の修正',
        ], $overrides);
    }

    /**
     * 修正申請を実行し、作成された申請レコードを取得する。
     */
    /**
     * 修正申請を実行し、作成された申請レコードを取得する。
     */
    private function submitCorrection(
        User $user,
        AttendanceRecord $attendanceRecord,
        array $overrides = []
    ): AttendanceRequest {
        $url = '/attendance/detail/'.$attendanceRecord->id;

        $response = $this->actingAs($user)
            ->from($url)
            ->post($url, $this->correctionData($overrides));

        $response->assertSessionHasNoErrors();

        $attendanceRequest = $attendanceRecord
            ->attendanceRequests()
            ->where('approval_status', '承認待ち')
            ->sole();

        $response->assertRedirect('/application/'.$attendanceRequest->id);

        return $attendanceRequest;
    }

    /**
     * 指定されたタブ内の申請理由が期待値と一致することを確認する。
     */
    private function assertApplicationTab(
        TestResponse $response,
        string $tabId,
        array $expectedComments
    ): void {
        $document = new DOMDocument;

        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$response->getContent(),
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        $xpath = new DOMXPath($document);

        $nodes = $xpath->query(
            '//*[@id="'.$tabId.'"]//tr/td[4]/p'
        );

        $actualComments = [];

        foreach ($nodes as $node) {
            $actualComments[] = trim($node->textContent);
        }

        $this->assertEqualsCanonicalizing(
            $expectedComments,
            $actualComments
        );
    }
}
