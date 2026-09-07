<?php

namespace App\Exceptions;

use RuntimeException;

class ApiV1Exception extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        public readonly string $title,
        string $detail,
        public readonly array $errors = [],
    ) {
        parent::__construct($detail);
    }
}
