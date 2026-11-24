<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_au_01_register_with_valid_data(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Registrasi berhasil. Kode OTP telah dikirim ke email.')
            ->assertJsonPath('data.email', 'budi@example.com')
            ->assertJsonPath('data.otp_expires_in', 300)
            ->assertJsonPath('data.resend_available_in', 60);

        $user = User::query()->where('email', 'budi@example.com')->first();

        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
        Mail::assertSent(OtpMail::class, 1);
    }

    public function test_au_02_register_with_verified_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('email');

        Mail::assertNothingSent();
    }

    public function test_au_03_register_unverified_email_updates_account_and_sends_new_otp(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Lama',
            'email' => 'budi@example.com',
            'password' => 'passwordLama123',
        ])->assertCreated();

        $firstHash = Otp::query()->first()->code_hash;

        $this->travel(61)->seconds();

        $this->postJson('/api/auth/register', [
            'name' => 'Budi Baru',
            'email' => 'budi@example.com',
            'password' => 'passwordBaru123',
        ])->assertCreated();

        $user = User::query()->where('email', 'budi@example.com')->first();

        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('Budi Baru', $user->name);
        $this->assertTrue(Hash::check('passwordBaru123', $user->password));
        $this->assertNotSame($firstHash, Otp::query()->first()->code_hash);
        $this->assertSame(1, User::query()->where('email', 'budi@example.com')->count());
        Mail::assertSent(OtpMail::class, 2);
    }

    public function test_au_04_register_password_shorter_than_eight_characters_is_rejected(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => '1234567',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors('password');

        Mail::assertNothingSent();
    }

    public function test_au_05_register_again_within_cooldown_is_rejected(): void
    {
        $payload = [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ];

        $this->postJson('/api/auth/register', $payload)->assertCreated();

        $response = $this->postJson('/api/auth/register', $payload);

        $response->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'OTP_COOLDOWN');

        $this->assertGreaterThan(0, $response->json('data.retry_after'));
        Mail::assertSent(OtpMail::class, 1);
    }

    public function test_au_06_verify_otp_with_correct_code(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])->assertCreated();

        $code = $this->otpCode();

        $response = $this->postJson('/api/auth/otp/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Email berhasil diverifikasi.')
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'token_type',
                    'user' => ['id', 'name', 'email'],
                ],
            ]);

        $this->assertSame('Bearer', $response->json('data.token_type'));

        $user = User::query()->where('email', 'budi@example.com')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseMissing('otps', [
            'user_id' => $user->id,
            'purpose' => 'register',
        ]);
    }

    public function test_au_07_verify_otp_with_wrong_code_reduces_attempts_left(): void
    {
        $this->registerUser();

        $code = $this->otpCode();

        $this->postJson('/api/auth/otp/verify', [
            'email' => 'budi@example.com',
            'code' => $this->wrongCode($code),
        ])
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'OTP_INVALID')
            ->assertJsonPath('data.attempts_left', 4);

        $this->assertDatabaseHas('otps', [
            'purpose' => 'register',
            'attempts' => 1,
        ]);
    }

    public function test_au_08_verify_otp_with_five_wrong_attempts_is_blocked(): void
    {
        $this->registerUser();

        $code = $this->otpCode();
        $wrongCode = $this->wrongCode($code);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->postJson('/api/auth/otp/verify', [
                'email' => 'budi@example.com',
                'code' => $wrongCode,
            ])
                ->assertStatus(422)
                ->assertJsonPath('code', 'OTP_INVALID');
        }

        $this->postJson('/api/auth/otp/verify', [
            'email' => 'budi@example.com',
            'code' => $wrongCode,
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'OTP_ATTEMPTS_EXCEEDED');

        $this->assertDatabaseMissing('otps', ['purpose' => 'register']);

        $this->postJson('/api/auth/otp/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_EXPIRED');
    }

    public function test_au_09_verify_expired_otp(): void
    {
        $this->registerUser();

        $code = $this->otpCode();

        $this->travel(6)->minutes();

        $this->postJson('/api/auth/otp/verify', [
            'email' => 'budi@example.com',
            'code' => $code,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'OTP_EXPIRED');

        $this->assertDatabaseMissing('otps', ['purpose' => 'register']);
    }

    public function test_au_10_otp_is_stored_as_a_64_character_hash(): void
    {
        $this->registerUser();

        $code = $this->otpCode();
        $otp = Otp::query()->where('purpose', 'register')->first();

        $this->assertNotNull($otp);
        $this->assertNotSame($code, $otp->code_hash);
        $this->assertSame(64, strlen($otp->code_hash));
        $this->assertStringNotContainsString($code, $otp->code_hash);
    }

    public function test_au_11_resend_before_cooldown_is_rejected(): void
    {
        $this->registerUser();

        $this->postJson('/api/auth/otp/resend', [
            'email' => 'budi@example.com',
            'purpose' => 'register',
        ])
            ->assertStatus(429)
            ->assertJsonPath('code', 'OTP_COOLDOWN');

        Mail::assertSent(OtpMail::class, 1);
    }

    public function test_au_12_resend_for_unknown_email_returns_generic_response(): void
    {
        $this->postJson('/api/auth/otp/resend', [
            'email' => 'tidak-ada@example.com',
            'purpose' => 'register',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Jika email terdaftar, kode OTP telah dikirim.');

        Mail::assertNothingSent();
    }

    public function test_au_13_login_with_correct_credentials(): void
    {
        User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'token_type',
                    'user' => ['id', 'name', 'email'],
                ],
            ]);

        $this->assertSame('Bearer', $response->json('data.token_type'));
    }

    public function test_au_14_login_with_wrong_password_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordSalah',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('errors', null);
    }

    public function test_au_15_login_with_unknown_email_is_rejected_with_same_message(): void
    {
        User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $wrongPassword = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordSalah',
        ]);

        $unknownEmail = $this->postJson('/api/auth/login', [
            'email' => 'tidak-ada@example.com',
            'password' => 'rahasia123',
        ]);

        $wrongPassword->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');
        $unknownEmail->assertUnauthorized()->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->assertSame($wrongPassword->json('message'), $unknownEmail->json('message'));
    }

    public function test_au_16_login_verified_password_for_unverified_account_is_rejected(): void
    {
        User::factory()->unverified()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');
    }

    public function test_au_17_wrong_password_for_unverified_account_does_not_reveal_status(): void
    {
        User::factory()->unverified()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordSalah',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_au_18_login_is_rate_limited_after_five_attempts(): void
    {
        User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'budi@example.com',
                'password' => 'passwordSalah',
            ])->assertUnauthorized();
        }

        $response = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'passwordSalah',
        ]);

        $response->assertStatus(429)
            ->assertJsonPath('code', 'TOO_MANY_REQUESTS');

        $this->assertGreaterThan(0, $response->json('data.retry_after'));
    }

    public function test_au_19_logout_revokes_current_token(): void
    {
        $user = User::factory()->create([
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ]);

        $token = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])->json('data.token');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertDatabaseCount('personal_access_tokens', 0);

        Auth::forgetGuards();

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_au_20_protected_endpoint_without_token_is_rejected(): void
    {
        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_au_21_email_is_normalized_for_register_and_login(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'Budi@Example.COM',
            'password' => 'rahasia123',
        ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'budi@example.com');

        $this->assertDatabaseHas('users', ['email' => 'budi@example.com']);

        $code = $this->otpCode();

        $this->postJson('/api/auth/otp/verify', [
            'email' => 'BUDI@EXAMPLE.COM',
            'code' => $code,
        ])->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => 'Budi@Example.com',
            'password' => 'rahasia123',
        ])->assertOk();
    }

    private function registerUser(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
        ])->assertCreated();
    }

    private function otpCode(string $purpose = 'register'): string
    {
        $mail = Mail::sent(OtpMail::class)
            ->last(fn (OtpMail $mail) => $mail->purpose === $purpose);

        $this->assertNotNull($mail, "OtpMail untuk purpose {$purpose} tidak ditemukan.");

        return $mail->code;
    }

    private function wrongCode(string $code): string
    {
        return str_pad((string) (((int) $code + 1) % 10000), 4, '0', STR_PAD_LEFT);
    }
}
