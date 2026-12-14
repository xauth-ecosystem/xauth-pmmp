<?php

/*
 *
 *  _          _   _     __  __  ____ _      __  __    _         _   _
 * | |   _   _| |_| |__ |  \/  |/ ___( )___  \ \/ /   / \  _   _| |_| |__
 * | |  | | | | __| '_ \| |\/| | |   |// __|  \  /   / _ \| | | | __| '_ \
 * | |__| |_| | |_| | | | |  | | |___  \__ \  /  \  / ___ \ |_| | |_| | | |
 * |_____\__,_|\__|_| |_|_|  |_|\____| |___/ /_/\_\/_/   \_\__,_|\__|_| |_|
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author LuthMC
 * @author Serhii Cherneha
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Domain\Exception;

use ChernegaSergiy\XAuth\Grpc\AuthErrorCode;

class AuthStepException extends XAuthException {

    public function __construct(
        string $message,
        private readonly int $grpcStatusCode = 0,
        private readonly int $errorCode = AuthErrorCode::AUTH_ERROR_NONE,
    ) {
        parent::__construct($message, $grpcStatusCode);
    }

    public function getGrpcStatusCode(): int {
        return $this->grpcStatusCode;
    }

    public function getErrorCode(): int {
        return $this->errorCode;
    }

    public function isFatal(): bool {
        return in_array($this->errorCode, [
            AuthErrorCode::AUTH_ERROR_ACCOUNT_LOCKED,
            AuthErrorCode::AUTH_ERROR_RATE_LIMITED_IP,
            AuthErrorCode::AUTH_ERROR_RATE_LIMITED_USERNAME,
        ], true) || $this->grpcStatusCode === 7 || $this->grpcStatusCode === 8;
    }
}
