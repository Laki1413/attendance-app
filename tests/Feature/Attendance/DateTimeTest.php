<?php

namespace Tests\Feature\Attendance;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DateTimeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 勤怠登録画面に現在の日時が正しく表示される。
     */
    public function test_current_datetime_is_displayed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:30:00'));

        $user = User::factory()->create([
            'admin_status' => 0,
            'attendance_status' => '勤務外',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertStatus(200);

        $response->assertViewIs('user.attendance-register');

        $response->assertSee('2026年12月1日(火)');
        $response->assertSee('09:30');

        $this->travelBack();
    }
}
