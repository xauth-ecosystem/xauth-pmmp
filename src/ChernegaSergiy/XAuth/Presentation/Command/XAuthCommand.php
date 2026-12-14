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

namespace ChernegaSergiy\XAuth\Presentation\Command;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use ChernegaSergiy\XAuth\Domain\Exception\NotRegisteredException;
use ChernegaSergiy\XAuth\Infrastructure\PluginControlService;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;
use SOFe\AwaitGenerator\Await;
use Throwable;

class XAuthCommand extends Command implements PluginOwned {
    use PluginOwnedTrait;

    public function __construct(
        private readonly AuthenticationFacade $authenticationService,
        private readonly AuthenticationFlowManager $authenticationFlowManager,
        private readonly PluginControlService $pluginControlService,
        private readonly TranslatorInterface $translator,
        private readonly PluginBase $plugin
    ) {
        parent::__construct(
            'xauth',
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.xauth_command_description', [], null),
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.xauth_command_usage', [], null)
        );
        $this->setPermission('xauth.command.admin');
    }

    public function execute(CommandSender $sender, string $label, array $args): bool {
        if (!$this->testPermission($sender)) {
            return false;
        }

        if (count($args) < 1) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_command_usage'));
            return false;
        }

        $subCommand = strtolower((string)array_shift($args));

        switch ($subCommand) {
            case 'help':
                $sender->sendMessage(
                    "§e--- XAuth Help ---\n" .
                    "§f/xauth lookup <player>: §7Look up player info from xauthd.\n" .
                    "§f/xauth forcepasswordchange <player>: §7Require password change on xauthd.\n" .
                    "§f/xauth status <list|end> [player]: §7Inspect or end online sessions.\n" .
                    "§f/xauth reload: §7Reload plugin configuration.\n" .
                    "§7Note: Account unban and password resets are managed via xauth-core admin CLI."
                );
                break;

            case 'lookup':
                if (count($args) !== 1) {
                    $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_lookup_usage'));
                    return false;
                }
                $playerName = (string)$args[0];
                Await::g2c(
                    $this->authenticationService->getPlayerLookupData($playerName),
                    function (?array $playerData) use ($sender, $playerName): void {
                        if ($playerData === null) {
                            $sender->sendMessage($this->translator->translateFor(
                                $sender,
                                'messages.player_not_registered',
                                ['player_name' => $playerName]
                            ));
                            return;
                        }
                        $sender->sendMessage($this->translator->translateFor(
                            $sender,
                            'messages.xauth_lookup_daemon_info',
                            $playerData
                        ));
                    },
                    fn () => $sender->sendMessage($this->translator->translateFor($sender, 'messages.unexpected_error'))
                );
                break;

            case 'forcepasswordchange':
            case 'forcepass':
                if (count($args) !== 1) {
                    $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_forcepasswordchange_usage'));
                    return false;
                }
                $playerName = (string)$args[0];
                Await::g2c(
                    $this->authenticationService->forcePasswordChangeByAdmin($playerName),
                    function () use ($sender, $playerName): void {
                        $sender->sendMessage($this->translator->translateFor(
                            $sender,
                            'messages.xauth_forcepasswordchange_success',
                            ['player_name' => $playerName]
                        ));
                    },
                    function (Throwable $e) use ($sender, $playerName): void {
                        if ($e instanceof NotRegisteredException) {
                            $sender->sendMessage($this->translator->translateFor(
                                $sender,
                                'messages.player_not_registered',
                                ['player_name' => $playerName]
                            ));
                        } else {
                            $sender->sendMessage($this->translator->translateFor($sender, 'messages.unexpected_error'));
                        }
                    }
                );
                break;

            case 'status':
                if (count($args) < 1) {
                    $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_status_usage'));
                    return false;
                }
                $statusSubCommand = strtolower((string)array_shift($args));
                if ($statusSubCommand === 'list') {
                    $onlinePlayers = $this->plugin->getServer()->getOnlinePlayers();
                    $sender->sendMessage($this->translator->translateFor(
                        $sender,
                        'messages.xauth_status_list_header',
                        ['count' => (string)count($onlinePlayers)]
                    ));
                    foreach ($onlinePlayers as $player) {
                        $status = $this->authenticationService->isPlayerAuthenticated($player)
                            ? $this->translator->translateFor($sender, 'messages.xauth_status_authenticated')
                            : $this->translator->translateFor($sender, 'messages.xauth_status_unauthenticated');
                        $sender->sendMessage('§f- ' . $player->getName() . ': ' . $status);
                    }
                } elseif ($statusSubCommand === 'end') {
                    if (count($args) !== 1) {
                        $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_status_end_usage'));
                        return false;
                    }
                    $playerName = (string)$args[0];
                    $player = $this->plugin->getServer()->getPlayerExact($playerName);
                    if ($player === null) {
                        $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_player_not_online'));
                        return false;
                    }
                    if (!$this->authenticationService->isPlayerAuthenticated($player)) {
                        $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_player_not_authenticated'));
                        return false;
                    }
                    Await::g2c(
                        $this->authenticationService->handleLogout($player),
                        function () use ($sender, $player): void {
                            $sender->sendMessage($this->translator->translateFor(
                                $sender,
                                'messages.xauth_status_end_success',
                                ['player_name' => $player->getName()]
                            ));
                            if ($player->isOnline()) {
                                $player->sendMessage($this->translator->translateFor($player, 'messages.session_ended_by_admin'));
                                $this->authenticationFlowManager->startAuthenticationFlow($player);
                            }
                        }
                    );
                } else {
                    $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_status_unknown_subcommand'));
                }
                break;

            case 'reload':
                $this->pluginControlService->reload(fn (Player $p): bool => $this->authenticationService->isPlayerAuthenticated($p));
                $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_reload_success'));
                break;

            default:
                $sender->sendMessage($this->translator->translateFor($sender, 'messages.xauth_unknown_subcommand'));
                break;
        }

        return true;
    }
}
