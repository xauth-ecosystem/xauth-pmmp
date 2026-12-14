<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Presentation\Command;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;
use SOFe\AwaitGenerator\Await;
use Throwable;

class LogoutCommand extends Command implements PluginOwned {
    use PluginOwnedTrait;

    public function __construct(
        private readonly AuthenticationFacade $authenticationService,
        private readonly AuthenticationFlowManager $authenticationFlowManager,
        private readonly TranslatorInterface $translator,
        private readonly PluginBase $plugin
    ) {
        parent::__construct(
            'logout',
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.logout_command_description', [], null),
            $this->translator->translate($this->translator->getDefaultLocale(), 'messages.logout_command_usage', [], null)
        );
        $this->setPermission('xauth.command.logout');
    }

    public function execute(CommandSender $sender, string $label, array $args): bool {
        $commandSettings = (array)$this->plugin->getConfig()->get('command_settings');

        if (isset($commandSettings['allow_logout_command']) && $commandSettings['allow_logout_command'] === false) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.logout_disabled'));
            return false;
        }

        if (!$sender instanceof Player) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.command_only_in_game'));
            return false;
        }

        if (!$this->authenticationService->isPlayerAuthenticated($sender)) {
            $sender->sendMessage($this->translator->translateFor($sender, 'messages.not_logged_in'));
            return false;
        }

        Await::g2c(
            $this->authenticationService->handleLogout($sender),
            function () use ($sender): void {
                if (!$sender->isOnline()) {
                    return;
                }
                $sender->sendMessage($this->translator->translateFor($sender, 'messages.logout_success'));
                $this->authenticationFlowManager->startAuthenticationFlow($sender);
            },
            function (Throwable $e) use ($sender): void {
                $sender->sendMessage($this->translator->translateFor($sender, 'messages.unexpected_error'));
                $this->plugin->getLogger()->error('An unexpected error occurred during logout: ' . $e->getMessage());
            }
        );

        return true;
    }
}
