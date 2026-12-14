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
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\DaemonStreamManager;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use pocketmine\plugin\PluginBase;

class PlayerSessionListener implements Listener {

    public function __construct(
        private PluginBase $plugin,
        private AuthenticationFacade $authenticationService,
        private AuthenticationFlowManager $authenticationFlowManager,
        private DaemonStreamManager $daemonStreamManager,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @param PlayerPreLoginEvent $event
     * @priority MONITOR
     */
    public function onPlayerPreLogin(PlayerPreLoginEvent $event): void {
        $ip = $event->getIp();
        $ipLimits = (array)$this->plugin->getConfig()->get('ip_limits');
        $maxJoinsPerIp = (int)($ipLimits['max_joins_per_ip'] ?? 0);

        if ($maxJoinsPerIp > 0) {
            $ipCount = 0;
            foreach ($this->plugin->getServer()->getOnlinePlayers() as $player) {
                if ($player->getNetworkSession()->getIp() === $ip) {
                    $ipCount++;
                }
            }

            if ($ipCount >= $maxJoinsPerIp) {
                $message = $this->translator->translate(
                    $this->translator->getDefaultLocale(),
                    'messages.ip_join_limit_exceeded'
                );
                $event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_BANNED, $message);
            }
        }
    }

    /**
     * @param PlayerJoinEvent $event
     * @priority HIGHEST
     */
    public function onJoin(PlayerJoinEvent $event): void {
        $player = $event->getPlayer();
        $this->daemonStreamManager->emitPlayerJoin($player);

        if ($this->authenticationService->isPlayerAuthenticated($player)) {
            return;
        }

        $this->authenticationFlowManager->startAuthenticationFlow($player);
    }

    public function onPlayerQuit(PlayerQuitEvent $event): void {
        $player = $event->getPlayer();
        $this->authenticationFlowManager->clearPlayerFlow($player);
        $this->authenticationService->handleQuit($player);
        $this->daemonStreamManager->emitPlayerQuit($player);
    }

    public function onPacketSend(DataPacketSendEvent $event): void {
        $playerListConfig = (array)$this->plugin->getConfig()->get('player_list_visibility', []);
        if ((bool)($playerListConfig['hide'] ?? true) === false) {
            return;
        }

        $packets = $event->getPackets();
        $modifiedPackets = [];
        $hasChanges = false;

        foreach ($packets as $packet) {
            if (!$packet instanceof PlayerListPacket || $packet->type !== PlayerListPacket::TYPE_ADD) {
                $modifiedPackets[] = $packet;
                continue;
            }

            $modifiedEntries = [];
            foreach ($packet->entries as $entry) {
                $player = $this->plugin->getServer()->getPlayerExact($entry->username);
                if ($player === null || !$this->authenticationService->isPlayerAuthenticated($player)) {
                    $hasChanges = true;
                    continue;
                }
                $modifiedEntries[] = $entry;
            }

            if ($modifiedEntries === []) {
                $hasChanges = true;
                continue;
            }

            if (count($modifiedEntries) !== count($packet->entries)) {
                $packet->entries = $modifiedEntries;
                $hasChanges = true;
            }

            $modifiedPackets[] = $packet;
        }

        if ($hasChanges) {
            $event->setPackets($modifiedPackets);
        }
    }
}
