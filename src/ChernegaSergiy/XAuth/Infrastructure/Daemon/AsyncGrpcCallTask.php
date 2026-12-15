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

use ChernegaSergiy\XAuth\Domain\Exception\AuthStepException;
use ChernegaSergiy\XAuth\Domain\Exception\DaemonUnavailableException;
use ChernegaSergiy\XAuth\Grpc\AuthServiceClient;
use ChernegaSergiy\XAuth\Grpc\AuthStepRequest;
use ChernegaSergiy\XAuth\Grpc\AuthStepResponse;
use ChernegaSergiy\XAuth\Grpc\EndSessionRequest;
use ChernegaSergiy\XAuth\Grpc\EndSessionResponse;
use ChernegaSergiy\XAuth\Grpc\ForcePasswordChangeRequest;
use ChernegaSergiy\XAuth\Grpc\ForcePasswordChangeResponse;
use ChernegaSergiy\XAuth\Grpc\PlayerInfoRequest;
use ChernegaSergiy\XAuth\Grpc\PlayerInfoResponse;
use ChernegaSergiy\XAuth\Grpc\SessionRequest;
use ChernegaSergiy\XAuth\Grpc\SessionResponse;
use Grpc\ChannelCredentials;
use pocketmine\scheduler\AsyncTask;
use Throwable;

class AsyncGrpcCallTask extends AsyncTask {

    private const TLS_KEY = 'callbacks';

    public function __construct(
        private string $method,
        private string $argsJson,
        private string $grpcAddress,
        private string $tlsCaCert,
        private int $timeoutSeconds,
        private string $autoloadPath,
    ) {}

    public function onRun(): void {
        if ($this->autoloadPath !== '' && is_file($this->autoloadPath)) {
            require_once $this->autoloadPath;
        }

        try {
            $args = json_decode($this->argsJson, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($args)) {
                $this->setResult(['ok' => false, 'code' => 13, 'error' => 'Invalid RPC arguments']);
                return;
            }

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

            $options = [
                'timeout' => max(1, $this->timeoutSeconds) * 1_000_000,
            ];

            $payload = $this->dispatch($client, $args, $options);
            $client->close();
            $this->setResult($payload);
        } catch (Throwable $e) {
            $this->setResult([
                'ok' => false,
                'code' => 13,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function dispatch(AuthServiceClient $client, array $args, array $options): array {
        return match ($this->method) {
            'ProcessAuthStep' => $this->callProcessAuthStep($client, $args, $options),
            'ValidateSession' => $this->callValidateSession($client, $args, $options),
            'EndSession' => $this->callEndSession($client, $args, $options),
            'GetPlayerInfo' => $this->callGetPlayerInfo($client, $args, $options),
            'ForcePasswordChange' => $this->callForcePasswordChange($client, $args, $options),
            default => ['ok' => false, 'code' => 12, 'error' => "Unsupported RPC method: {$this->method}"],
        };
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function callProcessAuthStep(AuthServiceClient $client, array $args, array $options): array {
        $req = (new AuthStepRequest())
            ->setUsername((string)($args['username'] ?? ''))
            ->setIpAddress((string)($args['ip_address'] ?? ''))
            ->setServerId((string)($args['server_id'] ?? ''))
            ->setStepType((string)($args['step_type'] ?? ''))
            ->setInputData((string)($args['input_data'] ?? ''))
            ->setFlowToken((string)($args['flow_token'] ?? ''));

        [$resp, $status] = $client->ProcessAuthStep($req, [], $options)->wait();
        if ($status->code !== \Grpc\STATUS_OK || !$resp instanceof AuthStepResponse) {
            return $this->statusError($status);
        }

        return [
            'ok' => true,
            'data' => [
                'success' => $resp->getSuccess(),
                'message' => $resp->getMessage(),
                'next_action' => $resp->getNextAction(),
                'session_token' => $resp->getSessionToken(),
                'flow_token' => $resp->getFlowToken(),
                'action_payload' => $resp->getActionPayload(),
                'error_code' => $resp->getErrorCode(),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function callValidateSession(AuthServiceClient $client, array $args, array $options): array {
        $req = (new SessionRequest())
            ->setSessionToken((string)($args['session_token'] ?? ''))
            ->setIpAddress((string)($args['ip_address'] ?? ''));

        [$resp, $status] = $client->ValidateSession($req, [], $options)->wait();
        if ($status->code !== \Grpc\STATUS_OK || !$resp instanceof SessionResponse) {
            return $this->statusError($status);
        }

        return [
            'ok' => true,
            'data' => [
                'is_valid' => $resp->getIsValid(),
                'username' => $resp->getUsername(),
                'expires_at' => (int)$resp->getExpiresAt(),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function callEndSession(AuthServiceClient $client, array $args, array $options): array {
        $req = (new EndSessionRequest())
            ->setUsername((string)($args['username'] ?? ''))
            ->setSessionToken((string)($args['session_token'] ?? ''));

        [$resp, $status] = $client->EndSession($req, [], $options)->wait();
        if ($status->code !== \Grpc\STATUS_OK || !$resp instanceof EndSessionResponse) {
            return $this->statusError($status);
        }

        return [
            'ok' => true,
            'data' => [
                'success' => $resp->getSuccess(),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function callGetPlayerInfo(AuthServiceClient $client, array $args, array $options): array {
        $req = (new PlayerInfoRequest())
            ->setTargetUsername((string)($args['target_username'] ?? ''))
            ->setRequestorId((string)($args['requestor_id'] ?? ''));

        [$resp, $status] = $client->GetPlayerInfo($req, [], $options)->wait();
        if ($status->code !== \Grpc\STATUS_OK || !$resp instanceof PlayerInfoResponse) {
            return $this->statusError($status);
        }

        return [
            'ok' => true,
            'data' => [
                'exists' => $resp->getExists(),
                'username' => $resp->getUsername(),
                'is_banned' => $resp->getIsBanned(),
                'has_2fa' => $resp->getHas2fa(),
                'last_ip' => $resp->getLastIp(),
                'last_login' => (int)$resp->getLastLogin(),
                'failed_attempts' => $resp->getFailedAttempts(),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function callForcePasswordChange(AuthServiceClient $client, array $args, array $options): array {
        $req = (new ForcePasswordChangeRequest())
            ->setTargetUsername((string)($args['target_username'] ?? ''))
            ->setImmediateKick((bool)($args['immediate_kick'] ?? false));

        [$resp, $status] = $client->ForcePasswordChange($req, [], $options)->wait();
        if ($status->code !== \Grpc\STATUS_OK || !$resp instanceof ForcePasswordChangeResponse) {
            return $this->statusError($status);
        }

        return [
            'ok' => true,
            'data' => [
                'success' => $resp->getSuccess(),
            ],
        ];
    }

    /**
     * @return array{ok: false, code: int, error: string}
     */
    private function statusError(object $status): array {
        $code = (int)($status->code ?? 2);
        $details = (string)($status->details ?? 'Unknown gRPC error');
        return [
            'ok' => false,
            'code' => $code,
            'error' => $details !== '' ? $details : "gRPC status code {$code}",
        ];
    }

    public function onCompletion(): void {
        /** @var array{0: callable, 1: callable} $callbacks */
        $callbacks = $this->fetchLocal(self::TLS_KEY);
        [$resolve, $reject] = $callbacks;

        $result = $this->getResult();
        if (!is_array($result) || !($result['ok'] ?? false)) {
            $code = (int)($result['code'] ?? 13);
            $error = (string)($result['error'] ?? 'Unknown gRPC error');
            if ($code === \Grpc\STATUS_UNAVAILABLE || $code === \Grpc\STATUS_DEADLINE_EXCEEDED) {
                $reject(new DaemonUnavailableException($error, $code));
            } else {
                $reject(new AuthStepException($error, $code));
            }
            return;
        }

        $resolve($result['data'] ?? []);
    }

    public function attachCallbacks(callable $resolve, callable $reject): void {
        $this->storeLocal(self::TLS_KEY, [$resolve, $reject]);
    }

    public static function callbacksKey(): string {
        return self::TLS_KEY;
    }
}
