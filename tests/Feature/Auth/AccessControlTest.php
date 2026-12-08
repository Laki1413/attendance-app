<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理者は一般ユーザー専用画面にアクセスできない。
     */
    public function test_admin_cannot_access_general_user_pages(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $this->actingAs($admin);

        $this->get('/attendance')->assertForbidden();
        $this->get('/attendance/list')->assertForbidden();
        $this->get('/attendance/detail/1')->assertForbidden();
        $this->get('/application/1')->assertForbidden();
        $this->get('/attendance/report')->assertForbidden();
        $this->post('/attendance')->assertForbidden();
        $this->post('/attendance/detail/1')->assertForbidden();
    }

    /**
     * 一般ユーザーは管理者専用画面・処理にアクセスできない。
     */
    public function test_general_user_cannot_access_admin_routes(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->actingAs($user);

        $this->get('/admin/attendance/list')->assertForbidden();
        $this->get('/admin/attendance/1')->assertForbidden();
        $this->post('/admin/attendance/1')->assertForbidden();
        $this->get('/admin/staff/list')->assertForbidden();
        $this->get('/admin/attendance/staff/1')->assertForbidden();
        $this->get('/stamp_correction_request/approve/1')->assertForbidden();
        $this->post('/stamp_correction_request/approve/1')->assertForbidden();
        $this->post('/export')->assertForbidden();
        $this->post('/admin/logout')->assertForbidden();

        $this->assertAuthenticatedAs($user);
    }

    /**
     * 未認証ユーザーは管理者専用ルートから管理者ログイン画面に遷移する。
     */
    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get('/admin/attendance/list')
            ->assertRedirect('/admin/login');

        $this->get('/stamp_correction_request/approve/1')
            ->assertRedirect('/admin/login');

        $this->post('/export')
            ->assertRedirect('/admin/login');
    }

    /**
     * ログイン済みの管理者は管理者用勤怠一覧画面に遷移する。
     */
    public function test_authenticated_admin_is_redirected_to_admin_attendance_list(): void
    {
        $admin = User::factory()->create([
            'admin_status' => 1,
        ]);

        $this->actingAs($admin);

        $this->get('/login')
            ->assertRedirect('/admin/attendance/list');

        $this->get('/admin/login')
            ->assertRedirect('/admin/attendance/list');

        $this->get('/register')
            ->assertRedirect('/admin/attendance/list');
    }

    /**
     * ログイン済みの一般ユーザーは勤怠登録画面に遷移する。
     */
    public function test_authenticated_general_user_is_redirected_to_attendance(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user);

        $this->get('/login')->assertRedirect('/attendance');
        $this->get('/admin/login')->assertRedirect('/attendance');
        $this->get('/register')->assertRedirect('/attendance');
    }

    /**
     * メール未認証の一般ユーザーはメール認証画面に遷移する。
     */
    public function test_unverified_user_is_redirected_to_email_verification(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
            'email_verified_at' => null,
        ]);

        $this->actingAs($user);

        $this->get('/login')->assertRedirect('/email/verify');
        $this->get('/admin/login')->assertRedirect('/email/verify');
        $this->get('/register')->assertRedirect('/email/verify');
    }
}
