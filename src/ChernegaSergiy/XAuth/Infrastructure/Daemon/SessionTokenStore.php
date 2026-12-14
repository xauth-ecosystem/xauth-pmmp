<?php

declare(strict_types=1);

namespace ChernegaSergiy\XAuth\Infrastructure\Daemon;

use JsonException;
use pocketmine\plugin\PluginBase;

/**
 * Persists xauthd session JWTs locally by lowercase username so auto-login
 * can call ValidateSession across PocketMine-MP server restarts.
 */
class SessionTokenStore {

    private string $filePath;

    /** @var array<string, string> */
    private array $tokens = [];

    public function __construct(private PluginBase $plugin) {
        $this->filePath = rtrim($this->plugin->getDataFolder(), "/\\") . DIRECTORY_SEPARATOR . "sessions.json";
        $this->load();
    }

    public function get(string $username): ?string {
        return $this->tokens[strtolower($username)] ?? null;
    }

    public function set(string $username, string $token): void {
        $key = strtolower($username);
        if (($this->tokens[$key] ?? null) === $token) {
            return;
        }
        $this->tokens[$key] = $token;
        $this->save();
    }

    public function remove(string $username): void {
        $key = strtolower($username);
        if (!isset($this->tokens[$key])) {
            return;
        }
        unset($this->tokens[$key]);
        $this->save();
    }

    public function load(): void {
        if (!is_file($this->filePath)) {
            $this->tokens = [];
            return;
        }

        $raw = @file_get_contents($this->filePath);
        if ($raw === false || $raw === "") {
            $this->tokens = [];
            return;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded)) {
                $this->tokens = [];
                return;
            }
            $this->tokens = array_filter(
                $decoded,
                static fn ($v, $k): bool => is_string($k) && is_string($v) && $v !== "",
                ARRAY_FILTER_USE_BOTH
            );
        } catch (JsonException $e) {
            $this->plugin->getLogger()->warning("Failed to parse sessions.json, starting empty: " . $e->getMessage());
            $this->tokens = [];
        }
    }

    public function save(): void {
        try {
            $encoded = json_encode($this->tokens, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->plugin->getLogger()->error("Failed to encode sessions.json: " . $e->getMessage());
            return;
        }

        @file_put_contents($this->filePath, $encoded, LOCK_EX);
    }
}
