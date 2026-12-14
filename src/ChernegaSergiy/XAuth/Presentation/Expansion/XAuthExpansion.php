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

namespace ChernegaSergiy\XAuth\Presentation\Expansion;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use MohamadRZ4\Placeholder\expansion\PlaceholderExpansion;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

class XAuthExpansion extends PlaceholderExpansion {

    protected $plugin;

    public function __construct(
        private AuthenticationFacade $authenticationService,
        private TranslatorInterface $translator,
        PluginBase $plugin,
    ) {
        $this->plugin = $plugin;
    }

    public function getIdentifier(): string {
        return "xauth";
    }

    public function getAuthor(): string {
        return "ChernegaSergiy, Luthfi";
    }

    public function getVersion(): string {
        return "2.0.0";
    }

    public function onPlaceholderRequest(?Player $player, string $placeholder): ?string {
        if ($player === null) {
            switch ($placeholder) {
                case "authenticated_players":
                    $count = 0;
                    foreach ($this->plugin->getServer()->getOnlinePlayers() as $onlinePlayer) {
                        if ($this->authenticationService->isPlayerAuthenticated($onlinePlayer)) {
                            $count++;
                        }
                    }
                    return (string)$count;
                case "unauthenticated_players":
                    $count = 0;
                    foreach ($this->plugin->getServer()->getOnlinePlayers() as $onlinePlayer) {
                        if (!$this->authenticationService->isPlayerAuthenticated($onlinePlayer)) {
                            $count++;
                        }
                    }
                    return (string)$count;
            }
            return null;
        }

        switch ($placeholder) {
            case "is_authenticated":
                return $this->getTranslatedText($placeholder, $this->authenticationService->isPlayerAuthenticated($player), $player);
            case "is_registered":
                return null;
            case "is_locked":
                return null;
        }

        return null;
    }

    private function getTranslatedText(string $placeholder, bool $value, Player $player): string {
        $key = "placeholders." . $placeholder . "." . ($value ? "true" : "false");
        $defaultValue = $value ? "Yes" : "No";
        return $this->translator->translateFor($player, $key);
    }
}
