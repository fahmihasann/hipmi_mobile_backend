<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Mail\OtpMail;
use App\Models\Otp;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OtpService
{
    private const TTL_SECONDS = 300;

    private const COOLDOWN_SECONDS = 60;

    private const MAX_ATTEMPTS = 5;

    public function ttlSeconds(): int
    {
        return self::TTL_SECONDS;
    }

    public function cooldownSeconds(): int
    {
        return self::COOLDOWN_SECONDS;
    }

    /**
     * Issue a new OTP and send it by email.
     *
     * @return int Seconds until another OTP may be requested.
     */
    public function issue(User $user, string $purpose): int
    {
        $existing = Otp::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->first();

        if ($existing !== null && $existing->last_sent_at !== null) {
            $elapsed = now()->getTimestamp() - $existing->last_sent_at->getTimestamp();

            if ($elapsed < self::COOLDOWN_SECONDS) {
                throw ApiException::otpCooldown(max(1, self::COOLDOWN_SECONDS - $elapsed));
            }
        }

        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);

        $otp = Otp::updateOrCreate(
            [
                'user_id' => $user->id,
                'purpose' => $purpose,
            ],
            [
                'code_hash' => $this->hashCode($user, $purpose, $code),
                'attempts' => 0,
                'expires_at' => now()->addSeconds(self::TTL_SECONDS),
                'last_sent_at' => now(),
            ],
        );

        try {
            Mail::to($user->email)->send(new OtpMail($user, $code, $purpose));
        } catch (Throwable $e) {
            $otp->delete();

            Log::error('Gagal mengirim email OTP.', [
                'user_id' => $user->id,
                'purpose' => $purpose,
                'error' => $e->getMessage(),
            ]);

            throw ApiException::mailSendFailed();
        }

        return self::COOLDOWN_SECONDS;
    }

    /**
     * Verify an OTP code.
     *
     * @throws ApiException
     */
    public function verify(User $user, string $purpose, string $code): void
    {
        $result = DB::transaction(function () use ($user, $purpose, $code): array {
            $otp = Otp::query()
                ->where('user_id', $user->id)
                ->where('purpose', $purpose)
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return ['status' => 'expired'];
            }

            if ($otp->expires_at->lessThanOrEqualTo(now())) {
                $otp->delete();

                return ['status' => 'expired'];
            }

            if (! hash_equals($otp->code_hash, $this->hashCode($user, $purpose, $code))) {
                $otp->attempts++;

                if ($otp->attempts >= self::MAX_ATTEMPTS) {
                    $otp->delete();

                    return ['status' => 'exceeded'];
                }

                $otp->save();

                return [
                    'status' => 'invalid',
                    'attempts_left' => self::MAX_ATTEMPTS - $otp->attempts,
                ];
            }

            $otp->delete();

            return ['status' => 'ok'];
        });

        if ($result['status'] === 'expired') {
            throw ApiException::otpExpired();
        }

        if ($result['status'] === 'exceeded') {
            throw ApiException::otpAttemptsExceeded();
        }

        if ($result['status'] === 'invalid') {
            throw ApiException::otpInvalid($result['attempts_left']);
        }
    }

    private function hashCode(User $user, string $purpose, string $code): string
    {
        return hash_hmac('sha256', $code.'|'.$user->id.'|'.$purpose, (string) config('app.key'));
    }
}
