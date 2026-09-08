<?php

namespace App\Support\MqttV1;

use RuntimeException;
use Throwable;

class MqttContractException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
