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

use ChernegaSergiy\XAuth\Domain\Event\FetchScopesEvent;
use ChernegaSergiy\XAuth\Grpc\AuthServiceClient;
use ChernegaSergiy\XAuth\Grpc\CoreCommand\CommandType;
use ChernegaSergiy\XAuth\Grpc\PluginEvent;
use ChernegaSergiy\XAuth\Grpc\PluginEvent\EventType;
use Closure;
use Grpc\ChannelCredentials;
use JsonException;
use pmmp\thread\Thread as NativeThread;
use pmmp\thread\ThreadSafeArray;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\snooze\SleeperHandlerEntry;
use Throwable;

/**
 * Coordinates the persistent ConnectServer gRPC stream and dispatches
 * incoming CoreCommands onto the PocketMine-MP main thread.
 */
class DaemonStreamManager {

    private ?DaemonStreamThread $thread = null;
    private ?ThreadSafeArray $incomingCommands = null;
    private ?SleeperHandlerEntry $sleeperEntry = null;
    private ?Closure $requireReauthHandler = null;

    public function __construct(
        private PluginBase $plugin,
        private string $autoloadPath,
    ) {}

    public function setRequireReauthHandler(Closure $handler): void {
        $this->requireReauthHandler = $handler;
    }

    public function start(): void {
        if ($this->thread !== null) {
            return;
        }

        $grpcAddress = (string)($this->plugin->getConfig()->getNested('xauthd.grpc_address') ?? '127.0.0.1:50051');
        $serverId = (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
        $tlsCaCert = (string)($this->plugin->getConfig()->getNested('xauthd.tls_ca_cert') ?? '');
        $reconnectSeconds = (int)($this->plugin->getConfig()->getNested('xauthd.reconnect_interval_seconds') ?? 5);

        $this->incomingCommands = new ThreadSafeArray();
        $this->sleeperEntry = $this->plugin->getServer()->getTickSleeper()->addNotifier(function (): void {
            $this->drainIncomingCommands();
        });

        $this->thread = new DaemonStreamThread(
            $grpcAddress,
            $serverId,
            $tlsCaCert,
            $reconnectSeconds,
            $this->autoloadPath,
            $this->incomingCommands,
            $this->sleeperEntry,
        );
        $this->thread->start(NativeThread::INHERIT_NONE);
    }

    public function stop(): void {
        if ($this->thread === null) {
            return;
        }

        $this->thread->requestStop();
        $this->sendServerStopSync();

        try {
            $this->thread->quit();
        } catch (Throwable) {
        }
        $this->thread = null;

        if ($this->sleeperEntry !== null) {
            $this->plugin->getServer()->getTickSleeper()->removeNotifier($this->sleeperEntry->getNotifierId());
            $this->sleeperEntry = null;
        }
        $this->incomingCommands = null;
    }

    public function emitPlayerJoin(Player $player): void {
        $this->submitEvent(
            EventType::PLAYER_JOIN,
            $player->getName(),
            $player->getNetworkSession()->getIp(),
            ''
        );
    }

    public function emitPlayerQuit(Player $player): void {
        $this->submitEvent(
            EventType::PLAYER_QUIT,
            $player->getName(),
            '',
            ''
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function emitScopeDataResponse(string $username, string $requestId, array $data): void {
        try {
            $payload = json_encode([
                'request_id' => $requestId,
                'data' => $data,
            ], JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->plugin->getLogger()->error("Failed to encode SCOPE_DATA_RESPONSE: " . $e->getMessage());
            return;
        }

        $this->submitEvent(
            EventType::SCOPE_DATA_RESPONSE,
            $username,
            '',
            $payload
        );
    }

    private function submitEvent(int $eventType, string $username, string $ipAddress, string $payload): void {
        $grpcAddress = (string)($this->plugin->getConfig()->getNested('xauthd.grpc_address') ?? '127.0.0.1:50051');
        $serverId = (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
        $tlsCaCert = (string)($this->plugin->getConfig()->getNested('xauthd.tls_ca_cert') ?? '');
        $timeoutSeconds = (int)($this->plugin->getConfig()->getNested('xauthd.request_timeout_seconds') ?? 5);

        $this->plugin->getServer()->getAsyncPool()->submitTask(new SendPluginEventTask(
            $grpcAddress,
            $tlsCaCert,
            $timeoutSeconds,
            $serverId,
            $eventType,
            $username,
            $ipAddress,
            $payload,
            $this->autoloadPath,
        ));
    }

    private function drainIncomingCommands(): void {
        if ($this->incomingCommands === null) {
            return;
        }

        while (($raw = $this->incomingCommands->shift()) !== null) {
            if (!is_string($raw)) {
                continue;
            }
            try {
                $cmd = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($cmd)) {
                continue;
            }

            $type = (int)($cmd['type'] ?? -1);
            $targetUsername = (string)($cmd['target_username'] ?? '');
            $payload = (string)($cmd['payload'] ?? '');

            $this->handleCommand($type, $targetUsername, $payload);
        }
    }

    private function handleCommand(int $type, string $targetUsername, string $payload): void {
        $player = $this->plugin->getServer()->getPlayerExact($targetUsername);
        if ($player === null || !$player->isOnline()) {
            return;
        }

        switch ($type) {
            case CommandType::KICK_PLAYER:
                $player->kick($payload !== '' ? $payload : "Disconnected by xauthd.");
                break;

            case CommandType::SEND_MESSAGE:
                if ($payload !== '') {
                    $player->sendMessage($payload);
                }
                break;

            case CommandType::REQUIRE_REAUTH:
                if ($this->requireReauthHandler !== null) {
                    ($this->requireReauthHandler)($player, $payload);
                }
                break;

            case CommandType::FETCH_SCOPES:
                $this->handleFetchScopes($player, $payload);
                break;

            case CommandType::FORCE_STATE_SYNC:
                $this->plugin->getLogger()->debug("Received FORCE_STATE_SYNC for {$player->getName()}.");
                break;
        }
    }

    private function handleFetchScopes(Player $player, string $payload): void {
        try {
            $decoded = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        if (!is_array($decoded) || !isset($decoded['request_id']) || !is_string($decoded['request_id'])) {
            return;
        }

        $requestId = $decoded['request_id'];
        $scopes = array_values(array_filter(
            (array)($decoded['scopes'] ?? []),
            static fn ($s): bool => is_string($s)
        ));

        $event = new FetchScopesEvent($player, $requestId, $scopes);
        $event->call();

        $this->emitScopeDataResponse($player->getName(), $requestId, $event->getResolvedData());
    }

    private function sendServerStopSync(): void {
        $grpcAddress = (string)($this->plugin->getConfig()->getNested('xauthd.grpc_address') ?? '127.0.0.1:50051');
        $serverId = (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
        $tlsCaCert = (string)($this->plugin->getConfig()->getNested('xauthd.tls_ca_cert') ?? '');

        try {
            $credentials = ChannelCredentials::createInsecure();
            if ($tlsCaCert !== '' && is_file($tlsCaCert)) {
                $pem = file_get_contents($tlsCaCert);
                if ($pem !== false) {
                    $credentials = ChannelCredentials::createSsl($pem);
                }
            }

            $client = new AuthServiceClient($grpcAddress, [
                'credentials' => $credentials,
            ]);
            $call = $client->ConnectServer([], ['timeout' => 1_000_000]);
            $stopEvent = (new PluginEvent())
                ->setServerId($serverId)
                ->setType(EventType::SERVER_STOP);

            $call->write($stopEvent);
            $call->writesDone();
            $call->getStatus();
            $client->close();
        } catch (Throwable) {
        }
    }
}
