<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Requests\Auth\VerifyResetOtpRequest;
use App\Models\User;
use App\Services\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    private const INVALID_RESET_MESSAGE = 'Sesi reset password tidak valid atau sudah kedaluwarsa.';

    public function __construct(private readonly OtpService $otpService) {}

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()
            ->where('email', $data['email'])
            ->whereNotNull('email_verified_at')
            ->first();

        $resendAvailableIn = $this->otpService->cooldownSeconds();

        if ($user !== null) {
            $resendAvailableIn = $this->otpService->issue($user, 'reset_password');
        }

        return ApiResponse::success([
            'otp_expires_in' => $this->otpService->ttlSeconds(),
            'resend_available_in' => $resendAvailableIn,
        ], 'Jika email terdaftar, kode OTP telah dikirim.');
    }

    public function verifyOtp(VerifyResetOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()
            ->where('email', $data['email'])
            ->whereNotNull('email_verified_at')
            ->first();

        if ($user === null) {
            throw ApiException::otpExpired();
        }

        $this->otpService->verify($user, 'reset_password', $data['code']);

        $resetToken = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => Hash::make($resetToken),
                'created_at' => now(),
            ],
        );

        return ApiResponse::success([
            'reset_token' => $resetToken,
            'expires_in' => 600,
        ], 'Kode OTP valid.');
    }

    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null) {
            throw ApiException::otpExpired(self::INVALID_RESET_MESSAGE);
        }

        $reset = DB::table('password_reset_tokens')
            ->where('email', $data['email'])
            ->first();

        if ($reset === null || $reset->created_at === null) {
            throw ApiException::otpExpired(self::INVALID_RESET_MESSAGE);
        }

        $isExpired = Carbon::parse($reset->created_at)->lessThan(now()->subMinutes(10));

        if ($isExpired || ! Hash::check($data['reset_token'], $reset->token)) {
            throw ApiException::otpExpired(self::INVALID_RESET_MESSAGE);
        }

        DB::transaction(function () use ($user, $data): void {
            $user->forceFill(['password' => $data['password']])->save();

            DB::table('password_reset_tokens')
                ->where('email', $user->email)
                ->delete();

            $user->tokens()->delete();
        });

        return ApiResponse::success(null, 'Password berhasil direset.');
    }
}
