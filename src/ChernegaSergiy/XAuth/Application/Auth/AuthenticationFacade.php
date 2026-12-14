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

namespace ChernegaSergiy\XAuth\Application\Auth;

use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationContext;
use ChernegaSergiy\XAuth\Application\Player\PlayerStateFacade;
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerDeauthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerPreAuthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerRegisterEvent;
use ChernegaSergiy\XAuth\Domain\Exception\NotRegisteredException;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\PlayerInfoResult;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\SessionTokenStore;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\XAuthDaemonClient;
use ChernegaSergiy\XAuth\Infrastructure\KickTaskManager;
use ChernegaSergiy\XAuth\Infrastructure\VisibilityManager;
use ChernegaSergiy\XAuth\Presentation\Title\TitleService;
use Generator;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use Throwable;

class AuthenticationFacade {

    /** @var array<string, bool> */
    private array $authenticatedPlayers = [];

    public function __construct(
        private PluginBase $plugin,
        private XAuthDaemonClient $daemonClient,
        private SessionTokenStore $sessionTokenStore,
        private PlayerStateFacade $playerStateService,
        private VisibilityManager $playerVisibilityService,
        private TitleService $titleManager,
        private KickTaskManager $kickTaskManager,
    ) {}

    public function finalizeAuthentication(
        Player $player,
        AuthenticationContext $context,
        string $sessionToken = '',
    ): void {
        $this->titleManager->clearTitle($player);
        $this->kickTaskManager->cancel($player);
        $this->authenticatePlayer($player);

        if ($sessionToken !== '') {
            $this->sessionTokenStore->set($player->getName(), $sessionToken);
        }

        $this->playerStateService->restorePlayerState($player);
        $this->playerVisibilityService->updatePlayerVisibility(
            $player,
            fn (Player $p): bool => $this->isPlayerAuthenticated($p)
        );

        if ($context->getLoginType() === PlayerPreAuthenticateEvent::LOGIN_TYPE_REGISTRATION) {
            (new PlayerRegisterEvent($player))->call();
        }

        (new PlayerAuthenticateEvent($player, $context->getLoginType()))->call();
    }

    public function authenticatePlayer(Player $player): void {
        $this->authenticatedPlayers[strtolower($player->getName())] = true;
    }

    public function deauthenticatePlayer(Player $player): void {
        unset($this->authenticatedPlayers[strtolower($player->getName())]);
    }

    public function isPlayerAuthenticated(Player $player): bool {
        return isset($this->authenticatedPlayers[strtolower($player->getName())]);
    }

    /**
     * @return string[]
     */
    public function getAuthenticatedPlayers(): array {
        return array_keys($this->authenticatedPlayers);
    }

    public function handleLogout(Player $player): Generator {
        $token = $this->sessionTokenStore->get($player->getName());
        $this->sessionTokenStore->remove($player->getName());

        if ($token !== null && $token !== '') {
            try {
                yield from $this->daemonClient->endSession($player->getName(), $token);
            } catch (Throwable $e) {
                $this->plugin->getLogger()->warning(
                    "Failed to end remote session on xauthd for {$player->getName()}: " . $e->getMessage()
                );
            }
        }

        if (!$player->isOnline()) {
            return;
        }

        $this->deauthenticatePlayer($player);
        $this->kickTaskManager->cancel($player);
        $this->playerStateService->protectPlayer($player);
        $this->playerVisibilityService->updatePlayerVisibility(
            $player,
            fn (Player $p): bool => $this->isPlayerAuthenticated($p)
        );

        (new PlayerDeauthenticateEvent($player, false))->call();
    }

    public function handleQuit(Player $player): void {
        $this->deauthenticatePlayer($player);
        $this->kickTaskManager->cancel($player);
        $this->titleManager->clearTitle($player);
        $this->playerStateService->restorePlayerState($player);
        (new PlayerDeauthenticateEvent($player, true))->call();
    }

    public function forcePasswordChangeByAdmin(string $playerName): Generator {
        $immediate = (bool)$this->plugin->getConfig()->getNested('command_settings.force_change_immediate', true);
        $success = yield from $this->daemonClient->forcePasswordChange($playerName, $immediate);
        if (!$success) {
            throw new NotRegisteredException();
        }
        $this->sessionTokenStore->remove($playerName);
        return $this->plugin->getServer()->getPlayerExact($playerName);
    }

    public function getPlayerLookupData(string $playerName): Generator {
        /** @var PlayerInfoResult $info */
        $info = yield from $this->daemonClient->getPlayerInfo($playerName, 'pmmp-admin');
        if (!$info->exists) {
            return null;
        }

        return [
            'player_name' => $info->username,
            'is_banned' => $info->isBanned ? 'Yes' : 'No',
            'has_2fa' => $info->has2fa ? 'Yes' : 'No',
            'last_ip' => $info->lastIp !== '' ? $info->lastIp : 'N/A',
            'last_login' => $info->lastLogin > 0 ? date('Y-m-d H:i:s', $info->lastLogin) : 'N/A',
            'failed_attempts' => (string)$info->failedAttempts,
        ];
    }
}
