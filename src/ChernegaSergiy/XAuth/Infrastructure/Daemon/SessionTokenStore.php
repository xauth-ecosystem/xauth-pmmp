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
