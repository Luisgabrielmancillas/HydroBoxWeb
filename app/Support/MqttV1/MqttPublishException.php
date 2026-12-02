<?php

namespace App\Support\MqttV1;

use RuntimeException;
use Throwable;

final class MqttPublishException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message = 'MQTT publication failed.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
