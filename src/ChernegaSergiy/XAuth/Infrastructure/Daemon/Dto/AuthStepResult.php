<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto;

readonly class AuthStepResult {

    public function __construct(
        public bool $success,
        public string $message,
        public string $nextAction,
        public string $sessionToken,
        public string $flowToken,
        public string $actionPayload,
    ) {}
}
