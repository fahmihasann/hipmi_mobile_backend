<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_pr_01_forgot_password_for_verified_account_sends_otp(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'budi@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, kode OTP telah dikirim.');

        Mail::assertSent(
            OtpMail::class,
            fn (OtpMail $mail) => $mail->purpose === 'reset_password' && $mail->user->is($user),
        );

        $this->assertDatabaseHas('otps', [
            'user_id' => $user->id,
            'purpose' => 'reset_password',
        ]);
    }

    public function test_pr_02_forgot_password_for_unknown_email_returns_generic_response(): void
    {
        $this->postJson('/api/auth/forgot-password', [
            'email' => 'tidak-ada@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, kode OTP telah dikirim.');

        Mail::assertNothingSent();
    }

    public function test_pr_03_forgot_password_for_unverified_account_sends_nothing(): void
    {
        User::factory()->unverified()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'budi@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, kode OTP telah dikirim.');

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('otps', ['purpose' => 'reset_password']);
    }

    public function test_pr_04_verify_reset_otp_returns_token_and_stores_only_hash(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/auth/forgot-password', [
            'email' => 'budi@example.com',
        ])->assertOk();

        $code = $this->otpCode('reset_password');

        $response = $this->postJson('/api/auth/forgot-password/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Kode OTP valid.')
            ->assertJsonPath('data.expires_in', 600);

        $resetToken = $response->json('data.reset_token');

        $this->assertIsString($resetToken);
        $this->assertSame(64, strlen($resetToken));

        $row = DB::table('password_reset_tokens')->where('email', $user->email)->first();

        $this->assertNotNull($row);
        $this->assertNotSame($resetToken, $row->token);
        $this->assertTrue(Hash::check($resetToken, $row->token));
    }

    public function test_pr_05_reset_password_with_valid_token_changes_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'passwordLama123',
        ]);

        $oldToken = $user->createToken('mobile')->plainTextToken;
        $resetToken = $this->requestResetToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'budi@example.com',
            'reset_token' => $resetToken,
            'password' => 'passwordBaru123',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertTrue(Hash::check('passwordBaru123', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordLama123',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordBaru123',
        ])->assertOk();

        $this->withToken($oldToken)
            ->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_pr_06_reset_password_with_wrong_token_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $this->requestResetToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'budi@example.com',
            'reset_token' => str_repeat('x', 64),
            'password' => 'passwordBaru123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_EXPIRED')
            ->assertJsonPath('message', 'Sesi reset password tidak valid atau sudah kedaluwarsa.');
    }

    public function test_pr_07_reset_after_eleven_minutes_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'passwordLama123',
        ]);

        $resetToken = $this->requestResetToken($user);

        $this->travel(11)->minutes();

        $this->postJson('/api/auth/reset-password', [
            'email' => 'budi@example.com',
            'reset_token' => $resetToken,
            'password' => 'passwordBaru123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_EXPIRED');

        $this->assertTrue(Hash::check('passwordLama123', $user->fresh()->password));
    }

    public function test_pr_08_reset_token_cannot_be_used_twice(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);

        $resetToken = $this->requestResetToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => 'budi@example.com',
            'reset_token' => $resetToken,
            'password' => 'passwordBaru123',
        ])->assertOk();

        $this->postJson('/api/auth/reset-password', [
            'email' => 'budi@example.com',
            'reset_token' => $resetToken,
            'password' => 'passwordLain123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_EXPIRED');
    }

    private function requestResetToken(User $user): string
    {
        $this->postJson('/api/auth/forgot-password', [
            'email' => $user->email,
        ])->assertOk();

        $code = $this->otpCode('reset_password');

        return $this->postJson('/api/auth/forgot-password/verify', [
            'email' => $user->email,
            'code' => $code,
        ])->assertOk()->json('data.reset_token');
    }

    private function otpCode(string $purpose = 'register'): string
    {
        $mail = Mail::sent(OtpMail::class)
            ->last(fn (OtpMail $mail) => $mail->purpose === $purpose);

        $this->assertNotNull($mail, "OtpMail untuk purpose {$purpose} tidak ditemukan.");

        return $mail->code;
    }
}
