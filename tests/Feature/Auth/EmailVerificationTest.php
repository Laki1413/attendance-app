<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 会員登録後、認証メールが送信されることを確認する。
     */
    public function test_verification_email_is_sent_after_registration(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'email_verified_at' => null,
        ]);

        $user = User::where('email', 'test@example.com')->firstOrFail();

        Notification::assertSentTo(
            $user,
            VerifyEmail::class,
            function (VerifyEmail $notification, array $channels, User $notifiable): bool {
                return in_array('mail', $channels, true)
                    && $notifiable->routeNotificationFor('mail', $notification) === 'test@example.com';
            }
        );
    }

    /**
     * メール認証誘導画面からメール認証サイトへ遷移できることを確認する。
     */
    public function test_verification_mail_site_can_be_accessed(): void
    {
        $user = User::factory()->unverified()->create([
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($user)
            ->get('/email/verify');

        $response->assertStatus(200);
        $response->assertViewIs('auth.verify-email');
        $response->assertSee('認証はこちらから');

        $document = new DOMDocument;
        $document->loadHTML(
            '<?xml encoding="UTF-8">'.$response->getContent(),
            LIBXML_NOERROR | LIBXML_NOWARNING
        );

        $xpath = new DOMXPath($document);

        $links = $xpath->query(
            '//a[normalize-space(.)="認証はこちらから"]'
        );

        $this->assertCount(1, $links);

        $link = $links->item(0);

        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame(
            'http://localhost:8025',
            $link->getAttribute('href')
        );
        $this->assertSame(
            '_blank',
            $link->getAttribute('target')
        );
    }

    /**
     * メール認証完了後、勤怠登録画面に遷移することを確認する。
     */
    public function test_user_is_redirected_to_attendance_after_verification(): void
    {
        $user = User::factory()->unverified()->create([
            'admin_status' => 0,
            'attendance_status' => '勤務外',
        ]);

        $this->assertFalse($user->hasVerifiedEmail());

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $response = $this->actingAs($user)
            ->get($verificationUrl);

        $response->assertRedirect('/attendance?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->get('/attendance')
            ->assertStatus(200)
            ->assertViewIs('user.attendance-register');
    }
}
