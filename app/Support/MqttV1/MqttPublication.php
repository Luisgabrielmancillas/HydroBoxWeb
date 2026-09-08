<?php

namespace App\Support\MqttV1;

final readonly class MqttPublication
{
    public function __construct(
        public string $messageId,
        public string $correlationId,
        public string $siteKey,
        public string $deviceKey,
        public string $schema,
        public string $topic,
        public string $payload,
        public int $attempt,
        public int $qos = 1,
        public bool $retained = false,
    ) {}
}
