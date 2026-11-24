<?php

namespace App\Exceptions;

use Exception;
use Throwable;

class ApiException extends Exception
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $httpStatus,
        public readonly mixed $data = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function unauthenticated(string $message = 'Anda belum login.'): self
    {
        return new self($message, 'UNAUTHENTICATED', 401);
    }

    public static function forbidden(string $message = 'Anda tidak berhak mengakses data ini.'): self
    {
        return new self($message, 'FORBIDDEN', 403);
    }

    public static function notFound(string $message = 'Data tidak ditemukan.'): self
    {
        return new self($message, 'NOT_FOUND', 404);
    }

    public static function invalidCredentials(): self
    {
        return new self('Email atau password salah.', 'INVALID_CREDENTIALS', 401);
    }

    public static function emailNotVerified(): self
    {
        return new self('Email belum diverifikasi. Silakan verifikasi kode OTP.', 'EMAIL_NOT_VERIFIED', 403);
    }

    public static function otpCooldown(int $retryAfter): self
    {
        return new self(
            "Kode OTP baru dapat dikirim dalam {$retryAfter} detik.",
            'OTP_COOLDOWN',
            429,
            ['retry_after' => $retryAfter],
        );
    }

    public static function otpInvalid(int $attemptsLeft): self
    {
        return new self('Kode OTP salah.', 'OTP_INVALID', 422, ['attempts_left' => $attemptsLeft]);
    }

    public static function otpExpired(string $message = 'Kode OTP tidak valid atau sudah kedaluwarsa.'): self
    {
        return new self($message, 'OTP_EXPIRED', 422);
    }

    public static function otpAttemptsExceeded(): self
    {
        return new self('Terlalu banyak percobaan OTP. Silakan minta kode baru.', 'OTP_ATTEMPTS_EXCEEDED', 429);
    }

    public static function mailSendFailed(): self
    {
        return new self('Gagal mengirim email OTP. Silakan coba lagi.', 'MAIL_SEND_FAILED', 503);
    }
}
