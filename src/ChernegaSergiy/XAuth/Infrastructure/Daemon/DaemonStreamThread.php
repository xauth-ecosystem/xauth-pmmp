<?php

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

            if ($this->running) {
                $sleepLoops = max(1, $this->reconnectIntervalSeconds) * 5;
                for ($i = 0; $i < $sleepLoops && $this->running; $i++) {
                    usleep(200_000);
                }
            }
        }
    }

    public function requestStop(): void {
        $this->running = false;
    }

    private function buildCredentials(): ChannelCredentials {
        if ($this->tlsCaCert !== '' && is_file($this->tlsCaCert)) {
            $pem = file_get_contents($this->tlsCaCert);
            if ($pem !== false) {
                return ChannelCredentials::createSsl($pem);
            }
        }
        return ChannelCredentials::createInsecure();
    }
}
