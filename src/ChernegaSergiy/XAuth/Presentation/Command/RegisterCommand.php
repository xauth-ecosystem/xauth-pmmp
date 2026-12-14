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
use ChernegaSergiy\XAuth\Domain\Exception\AuthStepException;
use ChernegaSergiy\XAuth\Domain\Exception\DaemonUnavailableException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;
use SOFe\AwaitGenerator\Await;
use Throwable;

class RegisterCommand extends Command implements PluginOwned {
    use PluginOwnedTrait;

    public function __construct(
        private readonly AuthenticationFacade $authenticationService,
        private readonly AuthenticationFlowManager $authenticationFlowManager,
        private readonly TranslatorInterface $translator,
        private readonly PluginBase $plugin
    ) {
        parent::__construct(
            'register',
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.register_command_description', [], null),
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.register_command_usage', [], null)
        );
        $this->setPermission('xauth.command.register');
    }

    public function execute(CommandSender $sender, string $label, array $args): bool {
        if (!$sender instanceof Player) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.command_only_in_game'));
            return false;
        }

        if ($this->authenticationService->isPlayerAuthenticated($sender)) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.already_logged_in'));
            return false;
        }

        $context = $this->authenticationFlowManager->getContextForPlayer($sender);
        if ($context === null || $context->getCurrentAction() !== 'require_register') {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.register_not_expected'));
            return false;
        }

        if (count($args) !== 2) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.register_usage'));
            return false;
        }

        $password = (string)$args[0];
        $confirmPassword = (string)$args[1];
        if ($password !== $confirmPassword) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.password_mismatch'));
            return false;
        }

        Await::g2c(
            $this->authenticationFlowManager->submitStep($sender, 'register', $password),
            static function (): void {},
            function (Throwable $e) use ($sender): void {
                if (!$sender->isOnline()) {
                    return;
                }
                if ($e instanceof DaemonUnavailableException) {
                    $sender->kick($this->translator->translateFor($sender, 'messages.daemon_unavailable'));
                    return;
                }
                if ($e instanceof AuthStepException) {
                    $message = $this->authenticationFlowManager->translateError($sender, $e);
                    if ($e->isFatal()) {
                        $sender->kick($message);
                    } else {
                        $sender->sendMessage($message);
                    }
                    return;
                }
                $sender->sendMessage($this->translator->translateFor($sender, 'messages.unexpected_error'));
                $this->plugin->getLogger()->error('Unexpected error during registration: ' . $e->getMessage());
            }
        );

        return true;
    }
}
