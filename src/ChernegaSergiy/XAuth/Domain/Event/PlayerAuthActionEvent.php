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

namespace ChernegaSergiy\XAuth\Domain\Event;

use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called when an unauthenticated player tries to perform a protected action,
 * such as moving, sending a command, or breaking a block. This event can be cancelled
 * to allow the action.
 */
class PlayerAuthActionEvent extends PlayerEvent implements Cancellable {
    use CancellableTrait;

    public const ACTION_MOVE = 'move';
    public const ACTION_COMMAND = 'command';
    public const ACTION_CHAT = 'chat';
    public const ACTION_BLOCK_BREAK = 'block_break';
    public const ACTION_BLOCK_PLACE = 'block_place';
    public const ACTION_INTERACT = 'interact';
    public const ACTION_ITEM_USE = 'item_use';
    public const ACTION_DROP_ITEM = 'drop_item';
    public const ACTION_PICKUP_ITEM = 'pickup_item';
    public const ACTION_INVENTORY_CHANGE = 'inventory_change';
    public const ACTION_INVENTORY_TRANSACTION = 'inventory_transaction';
    public const ACTION_CRAFT = 'craft';
    public const ACTION_DAMAGE_RECEIVE = 'damage_receive';
    public const ACTION_DAMAGE_DEAL = 'damage_deal';

    private string $actionType;

    public function __construct(Player $player, string $actionType) {
        $this->player = $player;
        $this->actionType = $actionType;
    }

    public function getActionType(): string {
        return $this->actionType;
    }
}
