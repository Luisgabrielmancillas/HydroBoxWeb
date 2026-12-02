<?php

namespace App\Support\SyncV1;

use RuntimeException;
use Throwable;

final class SyncContractException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
