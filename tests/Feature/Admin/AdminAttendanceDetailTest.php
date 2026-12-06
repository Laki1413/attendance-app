<?php

namespace Tests\Feature\Admin;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠詳細画面に表示されるデータが選択したものになっている。
     */
    public function test_selected_attendance_details_are_displayed(): void
    {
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

        $attendanceRecord = $this->createAttendanceRecord($firstUser);

        $firstBreak = $attendanceRecord
            ->attendanceBreaks()
            ->firstOrFail();

        $secondBreak = AttendanceBreak::create([
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '15:00:00',
            'break_out' => '15:15:00',
        ]);

        AttendanceRecord::create([
            'user_id' => $secondUser->id,
            'date' => '2026-12-02',
            'clock_in' => '08:00:00',
            'clock_out' => '17:00:00',
            'comment' => '別の勤怠情報',
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin/attendance/'.$attendanceRecord->id);

        $response->assertStatus(200);
        $response->assertViewIs('admin.admin-detail');
        $response->assertSee('勤怠詳細');

        $document = new DOMDocument;

        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$response->getContent(),
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        $xpath = new DOMXPath($document);

        $expectedInputs = [
            'name' => 'テストユーザーA',
            'new_date' => '12月1日',
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in[0]' => '12:00',
            'new_break_out[0]' => '13:00',
            'new_break_in[1]' => '15:00',
            'new_break_out[1]' => '15:15',
        ];

        foreach ($expectedInputs as $name => $value) {
            $nodes = $xpath->query(
                '//input[@name="'.$name.'"]'
            );

            $this->assertSame(1, $nodes->length);

            $this->assertSame(
                $value,
                $nodes->item(0)->getAttribute('value')
            );
        }

        $response->assertSee('value="2026年"', false);

        $commentNodes = $xpath->query(
            '//textarea[@name="comment"]'
        );

        $this->assertSame(1, $commentNodes->length);

        $this->assertSame(
            '通常勤務',
            trim($commentNodes->item(0)->textContent)
        );

        $response->assertDontSee('テストユーザーB');
        $response->assertDontSee('別の勤怠情報');

        $response->assertViewHas('user', function ($user) use ($firstUser) {
            return $user->id === $firstUser->id;
        });

        $response->assertViewHas('attendanceRecord', function ($data) use ($attendanceRecord, $firstBreak, $secondBreak) {
            return $data['id'] === $attendanceRecord->id
                && $data['year'] === '2026年'
                && $data['date'] === '12月1日'
                && $data['clock_in'] === '09:00'
                && $data['clock_out'] === '18:00'
                && $data['breaks'] === [
                    [
                        'id' => $firstBreak->id,
                        'break_in' => '12:00',
                        'break_out' => '13:00',
                    ],
                    [
                        'id' => $secondBreak->id,
                        'break_in' => '15:00',
                        'break_out' => '15:15',
                    ],
                ]
                && $data['comment'] === '通常勤務';
        });
    }

    /**
     * 出勤時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_clock_in_after_clock_out_is_invalid(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/admin/attendance/'.$attendanceRecord->id;

        $response = $this->actingAs($admin)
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

        $this->assertAttendanceUnchanged($attendanceRecord);
    }

    /**
     * 休憩開始時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_break_in_after_clock_out_is_invalid(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/admin/attendance/'.$attendanceRecord->id;

        $response = $this->actingAs($admin)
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

        $this->assertAttendanceUnchanged($attendanceRecord);
    }

    /**
     * 休憩終了時間が退勤時間より後になっている場合、
     * エラーメッセージが表示される。
     */
    public function test_break_out_after_clock_out_is_invalid(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/admin/attendance/'.$attendanceRecord->id;

        $response = $this->actingAs($admin)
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

        $this->assertAttendanceUnchanged($attendanceRecord);
    }

    /**
     * 備考欄が未入力の場合のエラーメッセージが表示される。
     */
    public function test_comment_is_required(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $attendanceRecord = $this->createAttendanceRecord($user);

        $url = '/admin/attendance/'.$attendanceRecord->id;

        $response = $this->actingAs($admin)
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

        $this->assertAttendanceUnchanged($attendanceRecord);
    }

    /**
     * テスト用の勤怠レコードと休憩情報を作成する。
     */
    private function createAttendanceRecord(User $user): AttendanceRecord
    {
        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => '2026-12-01',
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
     * 正常な修正データを作成し、指定された項目を上書きする。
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
     * バリデーションエラー発生時に元の勤怠情報が
     * 変更されていないことを確認する。
     */
    private function assertAttendanceUnchanged(
        AttendanceRecord $attendanceRecord
    ): void {
        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceRecord->id,
            'user_id' => $attendanceRecord->user_id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $attendanceRecord->id,
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('attendance_breaks', 1);
    }
}
