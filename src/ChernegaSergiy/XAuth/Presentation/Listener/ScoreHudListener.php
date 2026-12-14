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

namespace ChernegaSergiy\XAuth\Presentation\Listener;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerDeauthenticateEvent;
use ChernegaSergiy\XAuth\Domain\Event\PlayerRegisterEvent;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\PlayerInfoResult;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\XAuthDaemonClient;
use Generator;
use Ifera\ScoreHud\event\PlayerTagUpdateEvent;
use Ifera\ScoreHud\event\ServerTagsUpdateEvent;
use Ifera\ScoreHud\scoreboard\ScoreTag;
use Ifera\ScoreHud\ScoreHud;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\SingletonTrait;
use SOFe\AwaitGenerator\Await;
use Throwable;

class ScoreHudListener implements Listener {
    use SingletonTrait;

    public function __construct(
        private AuthenticationFacade $authenticationService,
        private XAuthDaemonClient $daemonClient,
        private TranslatorInterface $translator,
        private PluginBase $plugin,
    ) {
        self::setInstance($this);
    }

    public static function updatePlayerTags(Player $player): void {
        $instance = self::getInstance();
        if (!$instance instanceof self || !ScoreHud::getInstance() instanceof ScoreHud) {
            return;
        }

        Await::f2c(function () use ($instance, $player): Generator {
            $isAuthenticated = $instance->authenticationService->isPlayerAuthenticated($player);
            $isRegistered = false;
            $isLocked = false;

            try {
                /** @var PlayerInfoResult $info */
                $info = yield from $instance->daemonClient->getPlayerInfo($player->getName(), 'scorehud');
                $isRegistered = $info->exists;
                $isLocked = $info->isBanned;
            } catch (Throwable) {
            }

            if (!$player->isOnline()) {
                return;
            }

            (new PlayerTagUpdateEvent(
                $player,
                new ScoreTag('xauth.is_authenticated', $instance->getScoreHudBooleanText('is_authenticated', $isAuthenticated, $player))
            ))->call();
            (new PlayerTagUpdateEvent(
                $player,
                new ScoreTag('xauth.is_registered', $instance->getScoreHudBooleanText('is_registered', $isRegistered, $player))
            ))->call();
            (new PlayerTagUpdateEvent(
                $player,
                new ScoreTag('xauth.is_locked', $instance->getScoreHudBooleanText('is_locked', $isLocked, $player))
            ))->call();
        });
    }

    private function getScoreHudBooleanText(string $tag, bool $value, Player $player): string {
        $key = 'scorehud_tags.' . $tag . '.' . ($value ? 'true' : 'false');
        return $this->translator->translateFor($player, $key);
    }

    public static function updateGlobalTags(): void {
        $instance = self::getInstance();
        if (!$instance instanceof self || !ScoreHud::getInstance() instanceof ScoreHud) {
            return;
        }

        $authenticatedPlayers = count($instance->authenticationService->getAuthenticatedPlayers());
        $unauthenticatedPlayers = count($instance->plugin->getServer()->getOnlinePlayers()) - $authenticatedPlayers;

        (new ServerTagsUpdateEvent([
            new ScoreTag('xauth.authenticated_players', (string)$authenticatedPlayers),
            new ScoreTag('xauth.unauthenticated_players', (string)$unauthenticatedPlayers),
        ]))->call();
    }

    public function onPlayerAuthenticate(PlayerAuthenticateEvent $event): void {
        self::updatePlayerTags($event->getPlayer());
        self::updateGlobalTags();
    }

    public function onPlayerDeauthenticate(PlayerDeauthenticateEvent $event): void {
        self::updatePlayerTags($event->getPlayer());
        self::updateGlobalTags();
    }

    public function onPlayerRegister(PlayerRegisterEvent $event): void {
        self::updatePlayerTags($event->getPlayer());
        self::updateGlobalTags();
    }

    public function onPlayerJoin(PlayerJoinEvent $event): void {
        self::updatePlayerTags($event->getPlayer());
        self::updateGlobalTags();
    }
}
