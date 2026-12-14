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

namespace ChernegaSergiy\XAuth\Domain\Event;

use pocketmine\event\Event;
use pocketmine\player\Player;

/**
 * Dispatched when xauthd requests dynamic OAuth2 scopes (FETCH_SCOPES)
 * for an online player. Listeners populate values via setScopeValue().
 */
class FetchScopesEvent extends Event {

    /** @var array<string, mixed> */
    private array $resolvedData = [];

    /**
     * @param string[] $requestedScopes
     */
    public function __construct(
        private readonly Player $player,
        private readonly string $requestId,
        private readonly array $requestedScopes
    ) {}

    public function getPlayer(): Player {
        return $this->player;
    }

    public function getRequestId(): string {
        return $this->requestId;
    }

    /**
     * @return string[]
     */
    public function getRequestedScopes(): array {
        return $this->requestedScopes;
    }

    public function hasRequestedScope(string $scope): bool {
        return in_array($scope, $this->requestedScopes, true);
    }

    public function setScopeValue(string $scope, mixed $value): void {
        $this->resolvedData[$scope] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function getResolvedData(): array {
        return $this->resolvedData;
    }
}
