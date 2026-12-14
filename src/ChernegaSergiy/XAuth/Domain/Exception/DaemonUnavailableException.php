<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Domain\Exception;

class DaemonUnavailableException extends XAuthException {

    public function __construct(string $message = "xauthd daemon is unavailable.", int $code = 0) {
        parent::__construct($message, $code);
    }
}
