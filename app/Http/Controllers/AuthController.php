<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\ResendOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Hash dummy untuk menyamakan waktu respons saat email tidak ditemukan.
     */
    private const DUMMY_HASH = '$2y$10$v79UUOLETrcP48web9crYei3X.ec9UwnKsYxMN3r8.yCDiZ8ZDkV2';

    public function __construct(private readonly OtpService $otpService) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        if ($user !== null && $user->email_verified_at !== null) {
            throw ValidationException::withMessages([
                'email' => ['Email sudah terdaftar.'],
            ]);
        }

        if ($user === null) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        } else {
            $user->update([
                'name' => $data['name'],
                'password' => $data['password'],
            ]);
        }

        $resendAvailableIn = $this->otpService->issue($user, 'register');

        return ApiResponse::success([
            'email' => $user->email,
            'otp_expires_in' => $this->otpService->ttlSeconds(),
            'resend_available_in' => $resendAvailableIn,
        ], 'Registrasi berhasil. Kode OTP telah dikirim ke email.', 201);
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null || $user->email_verified_at !== null) {
            throw ApiException::otpExpired();
        }

        $this->otpService->verify($user, 'register', $data['code']);

        $user->forceFill(['email_verified_at' => now()])->save();

        return ApiResponse::success(
            $this->tokenData($user),
            'Email berhasil diverifikasi.',
        );
    }

    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        $canSend = $user !== null && (
            ($data['purpose'] === 'register' && $user->email_verified_at === null)
            || ($data['purpose'] === 'reset_password' && $user->email_verified_at !== null)
        );

        $resendAvailableIn = $this->otpService->cooldownSeconds();

        if ($canSend) {
            $resendAvailableIn = $this->otpService->issue($user, $data['purpose']);
        }

        return ApiResponse::success([
            'otp_expires_in' => $this->otpService->ttlSeconds(),
            'resend_available_in' => $resendAvailableIn,
        ], 'Jika email terdaftar, kode OTP telah dikirim.');
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        $passwordMatches = $user !== null
            ? Hash::check($data['password'], $user->password)
            : Hash::check($data['password'], self::DUMMY_HASH);

        if ($user === null || ! $passwordMatches) {
            throw ApiException::invalidCredentials();
        }

        if ($user->email_verified_at === null) {
            throw ApiException::emailNotVerified();
        }

        return ApiResponse::success(
            $this->tokenData($user),
            'Login berhasil.',
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Logout berhasil.');
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenData(User $user): array
    {
        return [
            'token' => $user->createToken('mobile')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => (new UserResource($user))->resolve(),
        ];
    }
}
