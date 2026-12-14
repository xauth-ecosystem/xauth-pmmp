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

use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\AuthStepResult;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\PlayerInfoResult;
use ChernegaSergiy\XAuth\Infrastructure\Daemon\Dto\SessionValidationResult;
use Generator;
use pocketmine\plugin\PluginBase;
use SOFe\AwaitGenerator\Await;

/**
 * Asynchronous unary gRPC client for xauthd backed by PocketMine's AsyncPool.
 */
class XAuthDaemonClient {

    public function __construct(
        private PluginBase $plugin,
        private string $autoloadPath,
    ) {}

    public function getServerId(): string {
        return (string)($this->plugin->getConfig()->getNested('xauthd.server_id') ?? 'pmmp-1');
    }

    public function processAuthStep(
        string $username,
        string $ipAddress,
        string $stepType,
        string $inputData = '',
        string $flowToken = '',
    ): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ProcessAuthStep', [
            'username' => $username,
            'ip_address' => $ipAddress,
            'server_id' => $this->getServerId(),
            'step_type' => $stepType,
            'input_data' => $inputData,
            'flow_token' => $flowToken,
        ]);

        return new AuthStepResult(
            (bool)($data['success'] ?? false),
            (string)($data['message'] ?? ''),
            (string)($data['next_action'] ?? ''),
            (string)($data['session_token'] ?? ''),
            (string)($data['flow_token'] ?? ''),
            (string)($data['action_payload'] ?? ''),
            (int)($data['error_code'] ?? 0),
        );
    }

    public function validateSession(string $sessionToken, string $ipAddress): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ValidateSession', [
            'session_token' => $sessionToken,
            'ip_address' => $ipAddress,
        ]);

        return new SessionValidationResult(
            (bool)($data['is_valid'] ?? false),
            (string)($data['username'] ?? ''),
            (int)($data['expires_at'] ?? 0),
        );
    }

    public function endSession(string $username, string $sessionToken): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('EndSession', [
            'username' => $username,
            'session_token' => $sessionToken,
        ]);

        return (bool)($data['success'] ?? false);
    }

    public function getPlayerInfo(string $targetUsername, string $requestorId = 'pmmp'): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('GetPlayerInfo', [
            'target_username' => $targetUsername,
            'requestor_id' => $requestorId,
        ]);

        return new PlayerInfoResult(
            (bool)($data['exists'] ?? false),
            (string)($data['username'] ?? $targetUsername),
            (bool)($data['is_banned'] ?? false),
            (bool)($data['has_2fa'] ?? false),
            (string)($data['last_ip'] ?? ''),
            (int)($data['last_login'] ?? 0),
            (int)($data['failed_attempts'] ?? 0),
        );
    }

    public function forcePasswordChange(string $targetUsername, bool $immediateKick): Generator {
        /** @var array<string, mixed> $data */
        $data = yield from $this->call('ForcePasswordChange', [
            'target_username' => $targetUsername,
            'immediate_kick' => $immediateKick,
        ]);

        return (bool)($data['success'] ?? false);
    }

    /**
     * @param array<string, mixed> $args
     */
    private function call(string $method, array $args): Generator {
        $grpcAddress = (string)($this->plugin->getConfig()->getNested('xauthd.grpc_address') ?? '127.0.0.1:50051');
        $tlsCaCert = (string)($this->plugin->getConfig()->getNested('xauthd.tls_ca_cert') ?? '');
        $timeoutSeconds = (int)($this->plugin->getConfig()->getNested('xauthd.request_timeout_seconds') ?? 5);
        $argsJson = json_encode($args, JSON_THROW_ON_ERROR);

        return yield from Await::promise(function ($resolve, $reject) use (
            $method,
            $argsJson,
            $grpcAddress,
            $tlsCaCert,
            $timeoutSeconds,
        ): void {
            $task = new AsyncGrpcCallTask(
                $method,
                $argsJson,
                $grpcAddress,
                $tlsCaCert,
                $timeoutSeconds,
                $this->autoloadPath,
            );
            $task->storeLocal(AsyncGrpcCallTask::callbacksKey(), [$resolve, $reject]);
            $this->plugin->getServer()->getAsyncPool()->submitTask($task);
        });
    }
}
