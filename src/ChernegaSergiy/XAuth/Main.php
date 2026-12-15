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

namespace ChernegaSergiy\XAuth;

use ChernegaSergiy\XAuth\Infrastructure\Container;
use pocketmine\plugin\PluginBase;
use Throwable;

class Main extends PluginBase {

    private ?Container $container = null;

    public function onEnable(): void {
        $autoloader = rtrim($this->getFile(), "/\\") . "/vendor/autoload.php";
        if (is_file($autoloader)) {
            require_once $autoloader;
        }

        if (!$this->checkGrpcRuntime()) {
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }

        $this->container = new Container($this, is_file($autoloader) ? $autoloader : '');

        try {
            $this->container->boot();
            $this->container->registerFramework();
        } catch (Throwable $e) {
            $this->getLogger()->error("Failed to initialize: " . $e->getMessage());
            $this->getServer()->getPluginManager()->disablePlugin($this);
        }
    }

    public function onDisable(): void {
        $this->container?->close();
    }

    public function getContainer(): ?Container {
        return $this->container;
    }

    private function checkGrpcRuntime(): bool {
        $missingExtensions = [];
        if (!extension_loaded("grpc")) {
            $missingExtensions[] = "grpc";
        }
        if (!extension_loaded("protobuf")) {
            $missingExtensions[] = "protobuf";
        }

        if ($missingExtensions !== []) {
            $this->getLogger()->critical(
                "Missing required PHP extensions: " . implode(", ", $missingExtensions) . ". " .
                "PocketMine-MP must run on a custom PHP binary compiled with ext-grpc and ext-protobuf to connect to xauthd."
            );
            return false;
        }

        if (!class_exists(\Grpc\BaseStub::class)) {
            $this->getLogger()->critical(
                "Missing grpc/grpc Composer dependency (Grpc\\BaseStub not found). " .
                "Run 'composer install --no-dev' inside the plugin directory."
            );
            return false;
        }

        return true;
    }
}
