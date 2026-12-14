<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Domain\Exception;

class AuthStepException extends XAuthException {

    public function __construct(
        string $message,
        private readonly int $grpcStatusCode = 0
    ) {
        parent::__construct($message, $grpcStatusCode);
    }

    public function getGrpcStatusCode(): int {
        return $this->grpcStatusCode;
    }
}
