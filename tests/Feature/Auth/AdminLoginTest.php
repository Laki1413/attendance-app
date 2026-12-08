<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * メールアドレスが入力されていない場合、バリデーションメッセージが表示される。
     */
    public function test_email_is_required(): void
    {
        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => '',
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin/login');

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
    }

    /**
     * パスワードが入力されていない場合、バリデーションメッセージが表示される。
     */
    public function test_password_is_required(): void
    {
        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => '',
        ]);

        $response->assertRedirect('/admin/login');

        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
    }

    /**
     * ログイン情報が誤っている場合、エラーメッセージが表示される。
     */
    public function test_login_fails_with_invalid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.com',
            'admin_status' => 1,
        ]);

        $response = $this->from('/admin/login')->post('/admin/login', [
            'email' => $user->email,
            'password' => 'wrongpassword',
        ]);

        $response->assertRedirect('/admin/login');

        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);

        $this->assertGuest();
    }

    /**
     * 管理者ログインの試行回数が制限される。
     */
    public function test_admin_login_is_rate_limited(): void
    {
        $user = User::factory()->create([
            'email' => 'throttle-admin@example.com',
            'admin_status' => 1,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $response = $this->from('/admin/login')->post('/admin/login', [
                'email' => $user->email,
                'password' => 'wrongpassword',
            ]);

            $response->assertRedirect('/admin/login');

            $response->assertSessionHasErrors([
                'email' => 'ログイン情報が登録されていません',
            ]);
        }

        $response = $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(429);

        $this->assertGuest();
    }
}
