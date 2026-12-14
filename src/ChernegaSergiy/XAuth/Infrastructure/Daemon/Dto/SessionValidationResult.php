<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto;

readonly class SessionValidationResult {

    public function __construct(
        public bool $isValid,
        public string $username,
        public int $expiresAt,
    ) {}
}
