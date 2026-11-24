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
}
