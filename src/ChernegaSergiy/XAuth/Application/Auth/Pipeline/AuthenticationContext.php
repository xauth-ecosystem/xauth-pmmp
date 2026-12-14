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

namespace ChernegaSergiy\XAuth\Application\Auth\Pipeline;

use ChernegaSergiy\XAuth\Domain\Event\PlayerPreAuthenticateEvent;

class AuthenticationContext {

    /** @var array<string, string> */
    private array $stepStatuses = [];

    private ?string $loginType = null;
    private string $flowToken = '';
    private string $currentAction = '';
    private string $actionMessage = '';
    private string $actionPayload = '';
    private int $failedAttempts = 0;

    public function setStepStatus(string $stepId, string $status): void {
        $this->stepStatuses[$stepId] = $status;
    }

    public function wasStepCompleted(string $stepId): bool {
        return ($this->stepStatuses[$stepId] ?? null) === 'completed';
    }

    /**
     * @return string[]
     */
    public function getCompletedSteps(): array {
        return array_keys($this->stepStatuses, 'completed', true);
    }

    public function setLoginType(string $type): void {
        $this->loginType = $type;
    }

    public function getLoginType(): string {
        return $this->loginType ?? PlayerPreAuthenticateEvent::LOGIN_TYPE_MANUAL;
    }

    public function setFlowToken(string $flowToken): void {
        $this->flowToken = $flowToken;
    }

    public function getFlowToken(): string {
        return $this->flowToken;
    }

    public function setCurrentAction(string $action): void {
        $this->currentAction = $action;
    }

    public function getCurrentAction(): string {
        return $this->currentAction;
    }

    public function setActionMessage(string $message): void {
        $this->actionMessage = $message;
    }

    public function getActionMessage(): string {
        return $this->actionMessage;
    }

    public function setActionPayload(string $payload): void {
        $this->actionPayload = $payload;
    }

    public function getActionPayload(): string {
        return $this->actionPayload;
    }

    public function incrementFailedAttempts(): int {
        return ++$this->failedAttempts;
    }

    public function getFailedAttempts(): int {
        return $this->failedAttempts;
    }
}
