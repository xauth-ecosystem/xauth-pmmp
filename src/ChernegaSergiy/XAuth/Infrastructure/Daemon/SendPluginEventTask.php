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

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon;

use ChernegaSergiy\XAuth\Grpc\AuthServiceClient;
use ChernegaSergiy\XAuth\Grpc\PluginEvent;
use Grpc\ChannelCredentials;
use pocketmine\scheduler\AsyncTask;
use Throwable;

/**
 * Sends a single PluginEvent to xauthd asynchronously via ConnectServer.
 */
class SendPluginEventTask extends AsyncTask {

    public function __construct(
        private string $grpcAddress,
        private string $tlsCaCert,
        private int $timeoutSeconds,
        private string $serverId,
        private int $eventType,
        private string $username,
        private string $ipAddress,
        private string $payload,
        private string $autoloadPath,
    ) {}

    public function onRun(): void {
        if ($this->autoloadPath !== '' && is_file($this->autoloadPath)) {
            require_once $this->autoloadPath;
        }

        try {
            $credentials = ChannelCredentials::createInsecure();
            if ($this->tlsCaCert !== '' && is_file($this->tlsCaCert)) {
                $pem = file_get_contents($this->tlsCaCert);
                if ($pem !== false) {
                    $credentials = ChannelCredentials::createSsl($pem);
                }
            }

            $client = new AuthServiceClient($this->grpcAddress, [
                'credentials' => $credentials,
            ]);

            $call = $client->ConnectServer([], [
                'timeout' => max(1, $this->timeoutSeconds) * 1_000_000,
            ]);

            $event = (new PluginEvent())
                ->setServerId($this->serverId)
                ->setType($this->eventType)
                ->setUsername($this->username)
                ->setIpAddress($this->ipAddress)
                ->setPayload($this->payload);

            $call->write($event);
            $call->writesDone();
            $call->getStatus();
            $client->close();
        } catch (Throwable $e) {
            $this->setResult($e->getMessage());
        }
    }
}
