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

namespace ChernegaSergiy\XAuth\Presentation\Listener;

use ChernegaSergiy\Language\TranslatorInterface;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerPreLoginEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\TextFormat;

class GeoIPListener implements Listener {

    public function __construct(
        private PluginBase $plugin,
        private TranslatorInterface $translator,
    ) {}

    public function onPlayerPreLogin(PlayerPreLoginEvent $event): void {
        $geoipConfig = (array)$this->plugin->getConfig()->get('geoip');
        $ip = $event->getIp();
        $isLocal = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        $countryList = (array)($geoipConfig['country-list'] ?? []);
        $mode = (string)($geoipConfig['mode'] ?? 'blacklist');

        $localKickMessage = $this->translator->translate($this->translator->getDefaultLocale(), "messages.geoip.kick.local", [], null);
        $countryKickMessage = $this->translator->translate($this->translator->getDefaultLocale(), "messages.geoip.kick.country", [], null);

        if ($isLocal) {
            $isListed = in_array("LOCALHOST", $countryList, true);
            if (($mode === "blacklist" && $isListed) || ($mode === "whitelist" && !$isListed)) {
                $event->setKickFlag(PlayerPreLoginEvent::KICK_FLAG_BANNED, $localKickMessage);
            }
            return;
        }

        $this->plugin->getServer()->getAsyncPool()->submitTask(new class($ip, $event->getPlayerInfo()->getUsername(), $geoipConfig, $countryKickMessage) extends \pocketmine\scheduler\AsyncTask {
            public function __construct(private string $ip, private string $username, private array $config, private string $kickMessage) {}

            public function onRun(): void {
                $url = "http://ip-api.com/json/" . $this->ip . "?fields=status,countryCode";
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 5);

                $resolve = [];
                $forcedHosts = $this->config["network"]["force-resolve-hosts"] ?? [];
                foreach($forcedHosts as $domain => $ip_address) {
                    $resolve[] = $domain . ":80:" . $ip_address;
                }
                if(!empty($resolve)){
                    curl_setopt($ch, CURLOPT_RESOLVE, $resolve);
                }

                $caPath = $this->config["network"]["custom-ca-bundle"] ?? "";
                if($caPath !== "" && file_exists($caPath)){
                    curl_setopt($ch, CURLOPT_CAINFO, $caPath);
                }

                $response = curl_exec($ch);
                $error = curl_error($ch);
                curl_close($ch);

                if ($response === false) {
                    $this->setResult(["success" => false, "error" => $error]);
                    return;
                }
                $this->setResult(["success" => true, "data" => json_decode($response, true)]);
            }

            public function onCompletion(): void {
                $server = \pocketmine\Server::getInstance();
                $result = $this->getResult();

                if (!$result["success"]) {
                    $server->getLogger()->warning("[XAuth GeoIP] Failed to fetch geo data for {$this->ip}: " . $result["error"]);
                    return;
                }

                $data = $result["data"];
                if (!isset($data["status"]) || $data["status"] !== "success" || !isset($data["countryCode"])) {
                    $server->getLogger()->warning("[XAuth GeoIP] Invalid response from API for {$this->ip}");
                    return;
                }

                $countryCode = $data["countryCode"];
                $mode = (string)($this->config["mode"] ?? "blacklist");
                $countryList = (array)($this->config["country-list"] ?? []);
                $isListed = in_array($countryCode, $countryList, true);

                if (($mode === "blacklist" && $isListed) || ($mode === "whitelist" && !$isListed)) {
                    $player = $server->getPlayerExact($this->username);
                    if($player !== null){
                        $player->kick($this->kickMessage);
                    }
                }
            }
        });
    }
}
