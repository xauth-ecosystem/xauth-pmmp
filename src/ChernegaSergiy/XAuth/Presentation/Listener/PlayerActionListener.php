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
use ChernegaSergiy\XAuth\Application\Auth\AuthenticationFacade;
use ChernegaSergiy\XAuth\Domain\Event\PlayerAuthActionEvent;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityItemPickupEvent;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\inventory\InventoryOpenEvent;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\server\CommandEvent;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

class PlayerActionListener implements Listener {

    public function __construct(
        private PluginBase $plugin,
        private AuthenticationFacade $authenticationService,
        private TranslatorInterface $translator,
    ) {}

    private function shouldCancelAction(Player $player, string $actionType): bool {
        if ($this->authenticationService->isPlayerAuthenticated($player)) {
            return false;
        }

        $restrictions = (array)$this->plugin->getConfig()->get('restrictions');

        $configKeyMap = [
            PlayerAuthActionEvent::ACTION_MOVE => 'allow_movement',
            PlayerAuthActionEvent::ACTION_CHAT => 'allow_chat',
            PlayerAuthActionEvent::ACTION_BLOCK_BREAK => 'allow_block_breaking',
            PlayerAuthActionEvent::ACTION_BLOCK_PLACE => 'allow_block_placing',
            PlayerAuthActionEvent::ACTION_INTERACT => 'allow_block_interaction',
            PlayerAuthActionEvent::ACTION_ITEM_USE => 'allow_item_use',
            PlayerAuthActionEvent::ACTION_DROP_ITEM => 'allow_item_dropping',
            PlayerAuthActionEvent::ACTION_PICKUP_ITEM => 'allow_item_pickup',
            PlayerAuthActionEvent::ACTION_INVENTORY_CHANGE => 'allow_inventory_open',
            PlayerAuthActionEvent::ACTION_INVENTORY_TRANSACTION => 'allow_inventory_transaction',
            PlayerAuthActionEvent::ACTION_CRAFT => 'allow_crafting',
            PlayerAuthActionEvent::ACTION_DAMAGE_RECEIVE => 'allow_damage_receive',
            PlayerAuthActionEvent::ACTION_DAMAGE_DEAL => 'allow_damage_deal',
        ];

        $configKey = $configKeyMap[$actionType] ?? null;
        if ($configKey === null) {
            return false;
        }

        $allowAction = (bool)($restrictions[$configKey] ?? true);
        if (!$allowAction) {
            return true;
        }

        $authEvent = new PlayerAuthActionEvent($player, $actionType);
        $authEvent->call();
        return $authEvent->isCancelled();
    }

    public function onPlayerMove(PlayerMoveEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_MOVE)) {
            $event->cancel();
        }
    }

    public function onPlayerChat(PlayerChatEvent $event): void {
        $player = $event->getPlayer();
        if ($this->shouldCancelAction($player, PlayerAuthActionEvent::ACTION_CHAT)) {
            $event->cancel();
            $message = $this->translator->translateFor($player, 'messages.chat_not_allowed');
            if ($message !== '') {
                $player->sendMessage($message);
            }
        }
    }

    public function onCommand(CommandEvent $event): void {
        $player = $event->getSender();
        if (!$player instanceof Player || $this->authenticationService->isPlayerAuthenticated($player)) {
            return;
        }

        $restrictions = (array)$this->plugin->getConfig()->get('restrictions');
        $command = strtolower(explode(' ', $event->getCommand())[0]);
        $allowedCommands = array_map('strtolower', (array)($restrictions['allowed_commands'] ?? []));

        if (in_array($command, $allowedCommands, true)) {
            return;
        }

        $authEvent = new PlayerAuthActionEvent($player, PlayerAuthActionEvent::ACTION_COMMAND);
        $authEvent->call();
        if ($authEvent->isCancelled()) {
            return;
        }

        $message = $this->translator->translateFor($player, 'messages.command_not_allowed');
        if ($message !== '') {
            $player->sendMessage($message);
        }
        $event->cancel();
    }

    public function onPlayerInteract(PlayerInteractEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_INTERACT)) {
            $event->cancel();
        }
    }

    public function onPlayerDropItem(PlayerDropItemEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_DROP_ITEM)) {
            $event->cancel();
        }
    }

    public function onEntityDamage(EntityDamageEvent $event): void {
        $victim = $event->getEntity();
        if ($victim instanceof Player && $this->shouldCancelAction($victim, PlayerAuthActionEvent::ACTION_DAMAGE_RECEIVE)) {
            $event->cancel();
            return;
        }

        if ($event instanceof EntityDamageByEntityEvent) {
            $damager = $event->getDamager();
            if ($damager instanceof Player && $this->shouldCancelAction($damager, PlayerAuthActionEvent::ACTION_DAMAGE_DEAL)) {
                $event->cancel();
            }
        }
    }

    public function onBlockBreak(BlockBreakEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_BLOCK_BREAK)) {
            $event->cancel();
        }
    }

    public function onBlockPlace(BlockPlaceEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_BLOCK_PLACE)) {
            $event->cancel();
        }
    }

    public function onPlayerItemUse(PlayerItemUseEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_ITEM_USE)) {
            $event->cancel();
        }
    }

    public function onEntityItemPickup(EntityItemPickupEvent $event): void {
        $entity = $event->getEntity();
        if ($entity instanceof Player && $this->shouldCancelAction($entity, PlayerAuthActionEvent::ACTION_PICKUP_ITEM)) {
            $event->cancel();
        }
    }

    public function onInventoryOpen(InventoryOpenEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_INVENTORY_CHANGE)) {
            $event->cancel();
        }
    }

    public function onInventoryTransaction(InventoryTransactionEvent $event): void {
        if ($this->shouldCancelAction($event->getTransaction()->getSource(), PlayerAuthActionEvent::ACTION_INVENTORY_TRANSACTION)) {
            $event->cancel();
        }
    }

    public function onCraftItem(CraftItemEvent $event): void {
        if ($this->shouldCancelAction($event->getPlayer(), PlayerAuthActionEvent::ACTION_CRAFT)) {
            $event->cancel();
        }
    }
}
