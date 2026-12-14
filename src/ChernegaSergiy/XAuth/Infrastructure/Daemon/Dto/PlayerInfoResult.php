<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto;

readonly class PlayerInfoResult {

    public function __construct(
        public bool $exists,
        public string $username,
        public bool $isBanned,
        public bool $has2fa,
        public string $lastIp,
        public int $lastLogin,
        public int $failedAttempts,
    ) {}
}
