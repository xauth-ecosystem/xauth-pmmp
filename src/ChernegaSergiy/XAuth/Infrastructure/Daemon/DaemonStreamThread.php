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
use ChernegaSergiy\XAuth\Grpc\CoreCommand;
use ChernegaSergiy\XAuth\Grpc\PluginEvent;
use ChernegaSergiy\XAuth\Grpc\PluginEvent\EventType;
use Grpc\ChannelCredentials;
use pmmp\thread\ThreadSafeArray;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\Thread;
use Throwable;

/**
 * Background thread maintaining the persistent ConnectServer gRPC stream
 * to receive CoreCommand messages from xauthd with zero main-thread blocking.
 */
class DaemonStreamThread extends Thread {

    private bool $running = true;

    public function __construct(
        private string $grpcAddress,
        private string $serverId,
        private string $tlsCaCert,
        private int $reconnectIntervalSeconds,
        private string $autoloadPath,
        private ThreadSafeArray $incomingCommands,
        private SleeperHandlerEntry $sleeperEntry,
    ) {}

    protected function onRun(): void {
        if ($this->autoloadPath !== '' && is_file($this->autoloadPath)) {
            require_once $this->autoloadPath;
        }

        $notifier = $this->sleeperEntry->createNotifier();

        while ($this->running) {
            try {
                $credentials = $this->buildCredentials();
                $client = new AuthServiceClient($this->grpcAddress, [
                    'credentials' => $credentials,
                ]);

                $call = $client->ConnectServer();

                $startEvent = (new PluginEvent())
                    ->setServerId($this->serverId)
                    ->setType(EventType::SERVER_START);

                $call->write($startEvent);

                while ($this->running) {
                    $command = $call->read();
                    if (!$command instanceof CoreCommand) {
                        break;
                    }

                    $this->incomingCommands[] = json_encode([
                        'type' => $command->getType(),
                        'target_username' => $command->getTargetUsername(),
                        'payload' => $command->getPayload(),
                    ], JSON_THROW_ON_ERROR);

                    $notifier->wakeupSleeper();
                }

                $call->writesDone();
                $client->close();
            } catch (Throwable) {
                // Reconnect loop handles transient xauthd unavailability.
            }

            $deadline = microtime(true) + max(1, $this->reconnectIntervalSeconds);
            $this->synchronized(function () use ($deadline): void {
                while ($this->running) {
                    $remainingUs = (int) (($deadline - microtime(true)) * 1_000_000);
                    if ($remainingUs <= 0) {
                        break;
                    }
                    $this->wait($remainingUs);
                }
            });
        }
    }

    public function requestStop(): void {
        $this->synchronized(function (): void {
            $this->running = false;
            $this->notify();
        });
    }

    private function buildCredentials(): ?ChannelCredentials {
        if ($this->tlsCaCert !== '' && is_file($this->tlsCaCert)) {
            $pem = file_get_contents($this->tlsCaCert);
            if ($pem !== false) {
                return ChannelCredentials::createSsl($pem);
            }
        }
        return ChannelCredentials::createInsecure();
    }
}
