<?php

namespace App\Services\X;

use RuntimeException;

class XApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $detail = '',
        public readonly bool $needsReconnect = false,
    ) {
        parent::__construct($message, $status);
    }
}
