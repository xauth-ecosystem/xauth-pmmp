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

namespace ChernegaSergiy\XAuth\Presentation\Form;

use ChernegaSergiy\Language\TranslatorInterface;
use ChernegaSergiy\XAuth\Application\Auth\Pipeline\AuthenticationFlowManager;
use ChernegaSergiy\XAuth\Domain\Exception\AuthStepException;
use ChernegaSergiy\XAuth\Domain\Exception\DaemonUnavailableException;
use ChernegaSergiy\XAuth\Presentation\Title\TitleService;
use jojoe77777\FormAPI\CustomForm;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use SOFe\AwaitGenerator\Await;
use Throwable;

class FormManager {

    public function __construct(
        private PluginBase $plugin,
        private TranslatorInterface $translator,
        private Config $configData,
        private AuthenticationFlowManager $authenticationFlowManager,
        private TitleService $titleService,
    ) {}

    public function promptAction(Player $player, string $nextAction, string $message): void {
        $formsEnabled = (bool)($this->configData->getNested('forms.enabled') ?? false);

        if ($nextAction === 'require_password') {
            $player->sendMessage($this->translator->translateFor($player, 'messages.login_prompt'));
            if ($formsEnabled) {
                $this->sendLoginForm($player);
            } else {
                $this->titleService->sendTitle($player, 'login_prompt', null, true);
            }
            return;
        }

        if ($nextAction === 'require_register') {
            $player->sendMessage($this->translator->translateFor($player, 'messages.register_prompt'));
            if ($formsEnabled) {
                $this->sendRegisterForm($player);
            } else {
                $this->titleService->sendTitle($player, 'register_prompt', null, true);
            }
            return;
        }

        if ($nextAction === 'require_totp') {
            $setupUri = str_starts_with($message, 'otpauth://') ? $message : null;
            if ($setupUri !== null) {
                $player->sendMessage($this->translator->translateFor(
                    $player,
                    'messages.totp_setup_uri',
                    ['uri' => $setupUri]
                ));
            }
            $player->sendMessage($this->translator->translateFor($player, 'messages.totp_prompt'));
            if ($formsEnabled) {
                $this->sendTotpForm($player, $setupUri);
            } else {
                $this->titleService->sendTitle($player, 'totp_prompt', null, true);
            }
        }
    }

    public function sendLoginForm(Player $player, ?string $errorMessage = null): void {
        $loginFormConfig = [
            'title' => $this->translator->translateFor($player, 'forms.login.title'),
            'content' => $this->translator->translateFor($player, 'forms.login.content'),
            'password_label' => $this->translator->translateFor($player, 'forms.login.password_label'),
            'password_placeholder' => $this->translator->translateFor($player, 'forms.login.password_placeholder'),
        ];

        $form = new CustomForm(function (Player $player, ?array $data): void {
            if ($data === null) {
                if ((bool)($this->configData->getNested('forms.kick-on-close') ?? false)) {
                    $player->kick($this->translator->translateFor($player, 'messages.login_form_closed'));
                } else {
                    $this->sendLoginForm($player);
                }
                return;
            }

            $password = (string)($data['password'] ?? '');

            Await::g2c(
                $this->authenticationFlowManager->submitStep($player, 'password', $password),
                static function (): void {},
                function (Throwable $e) use ($player): void {
                    if (!$player->isOnline()) {
                        return;
                    }
                    if ($e instanceof DaemonUnavailableException) {
                        $player->kick($this->translator->translateFor($player, 'messages.daemon_unavailable'));
                        return;
                    }
                    if ($e instanceof AuthStepException) {
                        $message = $this->authenticationFlowManager->translateError($player, $e);
                        if ($e->isFatal()) {
                            $player->kick($message);
                        } else {
                            $this->sendLoginForm($player, $message);
                        }
                        return;
                    }
                    $this->sendLoginForm($player, $this->translator->translateFor($player, 'messages.unexpected_error'));
                    $this->plugin->getLogger()->error('Unexpected error during form login: ' . $e->getMessage());
                }
            );
        });

        $form->setTitle((string)$loginFormConfig['title']);
        $content = (string)$loginFormConfig['content'];
        if ($content !== '') {
            $form->addLabel($content);
        }
        if ($errorMessage !== null) {
            $form->addLabel($errorMessage);
        }
        $form->addInput((string)$loginFormConfig['password_label'], (string)$loginFormConfig['password_placeholder'], null, 'password');
        $player->sendForm($form);
    }

    public function sendRegisterForm(Player $player, ?string $errorMessage = null): void {
        $registerFormConfig = [
            'title' => $this->translator->translateFor($player, 'forms.register.title'),
            'content' => $this->translator->translateFor($player, 'forms.register.content'),
            'password_label' => $this->translator->translateFor($player, 'forms.register.password_label'),
            'password_placeholder' => $this->translator->translateFor($player, 'forms.register.password_placeholder'),
            'confirm_password_label' => $this->translator->translateFor($player, 'forms.register.confirm_password_label'),
            'confirm_password_placeholder' => $this->translator->translateFor($player, 'forms.register.confirm_password_placeholder'),
        ];

        $form = new CustomForm(function (Player $player, ?array $data): void {
            if ($data === null) {
                if ((bool)($this->configData->getNested('forms.kick-on-close') ?? false)) {
                    $player->kick($this->translator->translateFor($player, 'messages.register_form_closed'));
                } else {
                    $this->sendRegisterForm($player);
                }
                return;
            }

            $rulesToggleEnabled = (bool)($this->configData->getNested('forms.register.rules_toggle.enabled') ?? false);
            if ($rulesToggleEnabled && !(bool)($data['rules_accepted'] ?? false)) {
                $this->sendRegisterForm($player, $this->translator->translateFor($player, 'messages.form_register_rules_not_accepted'));
                return;
            }

            $password = (string)($data['password'] ?? '');
            $confirmPassword = (string)($data['confirm_password'] ?? '');
            if ($password !== $confirmPassword) {
                $this->sendRegisterForm($player, $this->translator->translateFor($player, 'messages.password_mismatch'));
                return;
            }

            Await::g2c(
                $this->authenticationFlowManager->submitStep($player, 'register', $password),
                static function (): void {},
                function (Throwable $e) use ($player): void {
                    if (!$player->isOnline()) {
                        return;
                    }
                    if ($e instanceof DaemonUnavailableException) {
                        $player->kick($this->translator->translateFor($player, 'messages.daemon_unavailable'));
                        return;
                    }
                    if ($e instanceof AuthStepException) {
                        $message = $this->authenticationFlowManager->translateError($player, $e);
                        if ($e->isFatal()) {
                            $player->kick($message);
                        } else {
                            $this->sendRegisterForm($player, $message);
                        }
                        return;
                    }
                    $this->sendRegisterForm($player, $this->translator->translateFor($player, 'messages.unexpected_error'));
                    $this->plugin->getLogger()->error('Unexpected error during form registration: ' . $e->getMessage());
                }
            );
        });

        $form->setTitle((string)$registerFormConfig['title']);
        $content = (string)$registerFormConfig['content'];
        if ($content !== '') {
            $form->addLabel($content);
        }
        if ($errorMessage !== null) {
            $form->addLabel($errorMessage);
        }
        $rulesToggleEnabled = (bool)($this->configData->getNested('forms.register.rules_toggle.enabled') ?? false);
        if ($rulesToggleEnabled) {
            $rulesText = $this->translator->translateFor($player, 'forms.register.rules_text');
            if ($rulesText !== '') {
                $form->addLabel($rulesText);
            }
            $form->addToggle($this->translator->translateFor($player, 'forms.register.rules_toggle_label'), false, 'rules_accepted');
        }
        $form->addInput((string)$registerFormConfig['password_label'], (string)$registerFormConfig['password_placeholder'], null, 'password');
        $form->addInput((string)$registerFormConfig['confirm_password_label'], (string)$registerFormConfig['confirm_password_placeholder'], null, 'confirm_password');
        $player->sendForm($form);
    }

    public function sendTotpForm(Player $player, ?string $setupUri = null, ?string $errorMessage = null): void {
        $title = $this->translator->translateFor($player, 'forms.totp.title');
        $content = $setupUri !== null
            ? $this->translator->translateFor($player, 'forms.totp.setup_content', ['uri' => $setupUri])
            : $this->translator->translateFor($player, 'forms.totp.content');
        $codeLabel = $this->translator->translateFor($player, 'forms.totp.code_label');
        $codePlaceholder = $this->translator->translateFor($player, 'forms.totp.code_placeholder');

        $form = new CustomForm(function (Player $player, ?array $data) use ($setupUri): void {
            if ($data === null) {
                if ((bool)($this->configData->getNested('forms.kick-on-close') ?? false)) {
                    $player->kick($this->translator->translateFor($player, 'messages.login_form_closed'));
                } else {
                    $this->sendTotpForm($player, $setupUri);
                }
                return;
            }

            $code = trim((string)($data['code'] ?? ''));

            Await::g2c(
                $this->authenticationFlowManager->submitStep($player, 'totp', $code),
                static function (): void {},
                function (Throwable $e) use ($player, $setupUri): void {
                    if (!$player->isOnline()) {
                        return;
                    }
                    if ($e instanceof DaemonUnavailableException) {
                        $player->kick($this->translator->translateFor($player, 'messages.daemon_unavailable'));
                        return;
                    }
                    if ($e instanceof AuthStepException) {
                        $message = $this->authenticationFlowManager->translateError($player, $e);
                        if ($e->isFatal()) {
                            $player->kick($message);
                        } else {
                            $this->sendTotpForm($player, $setupUri, $message);
                        }
                        return;
                    }
                    $this->sendTotpForm($player, $setupUri, $this->translator->translateFor($player, 'messages.unexpected_error'));
                    $this->plugin->getLogger()->error('Unexpected error during TOTP form: ' . $e->getMessage());
                }
            );
        });

        $form->setTitle($title);
        if ($content !== '') {
            $form->addLabel($content);
        }
        if ($errorMessage !== null) {
            $form->addLabel($errorMessage);
        }
        $form->addInput($codeLabel, $codePlaceholder, null, 'code');
        $player->sendForm($form);
    }
}
