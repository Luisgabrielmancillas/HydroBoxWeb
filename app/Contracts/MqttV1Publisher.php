<?php

namespace App\Contracts;

use App\Support\MqttV1\MqttPublication;

interface MqttV1Publisher
{
    /**
     * Return only after QoS 1 transport acceptance (PUBACK). Implementations
     * must translate expected transport failures to MqttPublishException.
     */
    public function publish(MqttPublication $publication): void;
}
