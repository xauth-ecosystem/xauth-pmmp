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

namespace ChernegaSergiy\XAuth\Infrastructure;

use ChernegaSergiy\Language\PluginTranslator;
use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use ChernegaSergiy\XAuth\Application\Player\PlayerStateFacade;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\DaemonStreamManager;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\SessionTokenStore;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\XAuthDaemonClient;
use ChernegaSergiy\XAuth\Presentation\Command\LoginCommand;
use ChernegaSergiy\XAuth\Presentation\Command\LogoutCommand;
use ChernegaSergiy\XAuth\Presentation\Command\RegisterCommand;
use ChernegaSergiy\XAuth\Presentation\Command\TotpCommand;
use ChernegaSergiy\XAuth\Presentation\Command\XAuthCommand;
use ChernegaSergiy\XAuth\Presentation\Expansion\XAuthExpansion;
use ChernegaSergiy\XAuth\Presentation\Form\FormManager;
use ChernegaSergiy\XAuth\Presentation\Listener\GeoIPListener;
use ChernegaSergiy\XAuth\Presentation\Listener\PlayerActionListener;
use ChernegaSergiy\XAuth\Presentation\Listener\PlayerSessionListener;
use ChernegaSergiy\XAuth\Presentation\Listener\ScoreHudListener;
use ChernegaSergiy\XAuth\Presentation\Listener\WaterdogFixListener;
use ChernegaSergiy\XAuth\Presentation\Title\TitleService;
use Ifera\ScoreHud\ScoreHud;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;

class Container {

    private Config $configData;
    private TranslatorInterface $languageMessages;
    private SessionTokenStore $sessionTokenStore;
    private XAuthDaemonClient $daemonClient;
    private DaemonStreamManager $daemonStreamManager;
    private AuthenticationFacade $authenticationService;
    private PlayerStateFacade $playerStateService;
    private VisibilityManager $visibilityManager;
    private PluginControlService $pluginControlService;
    private AuthenticationFlowManager $authenticationFlowManager;
    private TitleService $titleService;
    private FormManager $formManager;
    private KickTaskManager $kickTaskManager;

    public function __construct(
        private PluginBase $plugin,
    ) {}

    public function boot(): void {
        $this->plugin->saveDefaultConfig();
        $this->plugin->saveResource('languages/en_US.yml');
        $this->plugin->saveResource('languages/id_ID.yml');
        $this->plugin->saveResource('languages/ru_RU.yml');
        $this->plugin->saveResource('languages/uk_UA.yml');

        $this->configData = $this->plugin->getConfig();
        $language = (string)$this->configData->get('language', 'en_US');
        $this->languageMessages = PluginTranslator::fromDirectory(
            $this->plugin,
            $this->plugin->getDataFolder() . 'languages',
            null,
            $language
        );

        $autoloadCandidate = rtrim($this->plugin->getFile(), '/\\') . '/vendor/autoload.php';
        $autoloadPath = is_file($autoloadCandidate) ? $autoloadCandidate : '';

        $this->sessionTokenStore = new SessionTokenStore($this->plugin);
        $this->daemonClient = new XAuthDaemonClient($this->plugin, $autoloadPath);
        $this->daemonStreamManager = new DaemonStreamManager($this->plugin, $autoloadPath);

        $this->visibilityManager = new VisibilityManager($this->plugin, $this->configData);
        $this->playerStateService = new PlayerStateFacade($this->plugin, $this->visibilityManager);
        $this->titleService = new TitleService($this->plugin, $this->languageMessages);
        $this->kickTaskManager = new KickTaskManager($this->plugin, $this->configData, $this->languageMessages);
        $this->pluginControlService = new PluginControlService($this->plugin, $this->visibilityManager);

        $this->authenticationService = new AuthenticationFacade(
            $this->plugin,
            $this->daemonClient,
            $this->sessionTokenStore,
            $this->playerStateService,
            $this->visibilityManager,
            $this->titleService,
            $this->kickTaskManager,
        );

        $this->authenticationFlowManager = new AuthenticationFlowManager(
            $this->plugin,
            $this->languageMessages,
            $this->daemonClient,
            $this->sessionTokenStore,
            $this->playerStateService,
            $this->authenticationService,
            $this->visibilityManager,
            $this->titleService,
            $this->kickTaskManager,
        );

        $this->formManager = new FormManager(
            $this->plugin,
            $this->languageMessages,
            $this->configData,
            $this->authenticationFlowManager,
            $this->titleService,
        );

        $this->authenticationFlowManager->setPromptHandler(
            function (Player $player, string $nextAction, string $message): void {
                $this->formManager->promptAction($player, $nextAction, $message);
            }
        );

        $this->daemonStreamManager->setRequireReauthHandler(
            function (Player $player, string $reason): void {
                $this->authenticationService->deauthenticatePlayer($player);
                $this->sessionTokenStore->remove($player->getName());
                if ($reason !== '') {
                    $player->sendMessage('§e' . $reason);
                }
                $this->authenticationFlowManager->startAuthenticationFlow($player);
            }
        );

        $this->checkConfigVersion();
    }

    public function registerFramework(): void {
        $this->daemonStreamManager->start();

        $pluginManager = $this->plugin->getServer()->getPluginManager();
        $pluginManager->registerEvents(
            new PlayerActionListener($this->plugin, $this->authenticationService, $this->languageMessages),
            $this->plugin
        );
        $pluginManager->registerEvents(
            new PlayerSessionListener(
                $this->plugin,
                $this->authenticationService,
                $this->authenticationFlowManager,
                $this->daemonStreamManager,
                $this->languageMessages,
            ),
            $this->plugin
        );

        if ((bool)($this->configData->getNested('waterdog-fix.enabled') ?? false)) {
            if ($this->plugin->getServer()->getConfigGroup()->getPropertyBool('player.verify-xuid', true)) {
                $this->plugin->getLogger()->warning(
                    "XAuth's WaterdogPE fix may not work correctly. To prevent issues, set 'player.verify-xuid' in pocketmine.yml to 'false'"
                );
            }
            if ($this->plugin->getServer()->getOnlineMode()) {
                $this->plugin->getLogger()->alert(
                    "XAuth's WaterdogPE fix is not compatible with online mode. Please set 'xbox-auth' in server.properties to 'off'"
                );
            }
            $pluginManager->registerEvents(
                new WaterdogFixListener($this->plugin, $this->languageMessages),
                $this->plugin
            );
            $this->plugin->getLogger()->info('WaterdogPE fix enabled!');
        }

        if ((bool)($this->configData->getNested('geoip.enabled') ?? false)) {
            $pluginManager->registerEvents(
                new GeoIPListener($this->plugin, $this->languageMessages),
                $this->plugin
            );
        }

        $scoreHudPlugin = $pluginManager->getPlugin('ScoreHud');
        if ($scoreHudPlugin instanceof ScoreHud) {
            $pluginManager->registerEvents(
                new ScoreHudListener($this->authenticationService, $this->daemonClient, $this->languageMessages, $this->plugin),
                $this->plugin
            );
        }

        $placeholderAPI = $pluginManager->getPlugin('PlaceholderAPI');
        if ($placeholderAPI instanceof \MohamadRZ4\Placeholder\PlaceholderAPI) {
            $placeholderAPI->registerExpansion(
                new XAuthExpansion($this->authenticationService, $this->languageMessages, $this->plugin)
            );
        }

        $commandMap = $this->plugin->getServer()->getCommandMap();
        $commandMap->register('register', new RegisterCommand(
            $this->authenticationService,
            $this->authenticationFlowManager,
            $this->languageMessages,
            $this->plugin
        ));
        $commandMap->register('login', new LoginCommand(
            $this->authenticationService,
            $this->authenticationFlowManager,
            $this->languageMessages,
            $this->plugin
        ));
        $commandMap->register('totp', new TotpCommand(
            $this->authenticationService,
            $this->authenticationFlowManager,
            $this->languageMessages,
            $this->plugin
        ));
        $commandMap->register('logout', new LogoutCommand(
            $this->authenticationService,
            $this->authenticationFlowManager,
            $this->languageMessages,
            $this->plugin
        ));
        $commandMap->register('xauth', new XAuthCommand(
            $this->authenticationService,
            $this->authenticationFlowManager,
            $this->pluginControlService,
            $this->languageMessages,
            $this->plugin
        ));
    }

    public function getAuthenticationService(): AuthenticationFacade {
        return $this->authenticationService;
    }

    public function getAuthenticationFlowManager(): AuthenticationFlowManager {
        return $this->authenticationFlowManager;
    }

    public function getDaemonClient(): XAuthDaemonClient {
        return $this->daemonClient;
    }

    public function getDaemonStreamManager(): DaemonStreamManager {
        return $this->daemonStreamManager;
    }

    public function getSessionTokenStore(): SessionTokenStore {
        return $this->sessionTokenStore;
    }

    public function getPlayerStateService(): PlayerStateFacade {
        return $this->playerStateService;
    }

    public function getVisibilityManager(): VisibilityManager {
        return $this->visibilityManager;
    }

    private function checkConfigVersion(): void {
        $currentVersion = (float)$this->configData->get('config-version', 1.0);
        if ($currentVersion < 2.0) {
            $message = $this->languageMessages->translate(
                $this->languageMessages->getDefaultLocale(),
                'messages.config_outdated_warning',
                [],
                null
            );
            $this->plugin->getLogger()->warning($message);
        }
    }

    public function close(): void {
        $this->daemonStreamManager->stop();
        $this->sessionTokenStore->save();
    }
}
