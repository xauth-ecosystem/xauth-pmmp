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

use ChernegaSergiy\XAuth\Domain\Player\PlayerState;
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;

/**
 * Called before a player's state (inventory, position, etc.) is restored after successful authentication.
 * This event can be cancelled to prevent the state from being restored.
 */
class PlayerStateRestoreEvent extends PlayerEvent implements Cancellable {
    use CancellableTrait;

    private PlayerState $state;

    public function __construct(Player $player, PlayerState $state) {
        $this->player = $player;
        $this->state = $state;
    }

    /**
     * Returns the state that is about to be restored.
     * You can modify this object, but it's not recommended.
     */
    public function getState(): PlayerState {
        return $this->state;
    }
}
