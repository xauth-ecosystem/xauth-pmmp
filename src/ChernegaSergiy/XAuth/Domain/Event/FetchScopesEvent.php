<?php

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
