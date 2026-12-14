<?php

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
