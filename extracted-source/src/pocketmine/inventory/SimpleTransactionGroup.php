<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
*/

namespace pocketmine\inventory;

use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\Server;

/**
 * This TransactionGroup only allows doing Transaction between one / two inventories
 */
class SimpleTransactionGroup implements TransactionGroup{
	private $creationTime;
	protected $hasExecuted = false;
	protected $isExecuting = false;
	/** @var Player */
	protected $source = null;

	/** @var Inventory[] */
	protected $inventories = [];

	/** @var Transaction[] */
	protected $transactions = [];

	/**
	 * @param Player $source
	 */
	public function __construct(Player $source = null){
		$this->creationTime = microtime(true);
		$this->source = $source;
	}

	/**
	 * @return Player
	 */
	public function getSource(){
		return $this->source;
	}

	public function getCreationTime(){
		return $this->creationTime;
	}

	public function getInventories(){
		return $this->inventories;
	}

	public function getTransactions(){
		return $this->transactions;
	}

	public function addTransaction(Transaction $transaction){
		if(isset($this->transactions[spl_object_hash($transaction)])){
			return;
		}
		foreach($this->transactions as $hash => $tx){
			if($tx->getInventory() === $transaction->getInventory() and $tx->getSlot() === $transaction->getSlot()){
				if($transaction->getCreationTime() >= $tx->getCreationTime()){
					unset($this->transactions[$hash]);
				}else{
					return;
				}
			}
		}
		$this->transactions[spl_object_hash($transaction)] = $transaction;
		$this->inventories[spl_object_hash($transaction->getInventory())] = $transaction->getInventory();
	}

	/**
	 * @param Item[] $needItems
	 * @param Item[] $haveItems
	 *
	 * @return bool
	 */
	protected function matchItems(array &$needItems, array &$haveItems){
		foreach($this->transactions as $key => $ts){
			if($ts->getTargetItem()->getId() !== Item::AIR){
				$needItems[] = $ts->getTargetItem();
			}
			$checkSourceItem = $ts->getInventory()->getItem($ts->getSlot());
			$sourceItem = $ts->getSourceItem();
			if(!$checkSourceItem->deepEquals($sourceItem) or $sourceItem->getCount() !== $checkSourceItem->getCount()){
				return false;
			}
			if($sourceItem->getId() !== Item::AIR){
				$haveItems[] = $sourceItem;
			}
		}

		foreach($needItems as $i => $needItem){
			foreach($haveItems as $j => $haveItem){
				if($needItem->deepEquals($haveItem)){
					$amount = min($needItem->getCount(), $haveItem->getCount());
					$needItem->setCount($needItem->getCount() - $amount);
					$haveItem->setCount($haveItem->getCount() - $amount);
					if($haveItem->getCount() === 0){
						unset($haveItems[$j]);
					}
					if($needItem->getCount() === 0){
						unset($needItems[$i]);
						break;
					}
				}
			}
		}

		return true;
	}

	public function canExecute(){
		$haveItems = [];
		$needItems = [];

		return $this->matchItems($haveItems, $needItems) and count($haveItems) === 0 and count($needItems) === 0 and count($this->transactions) > 0;
	}

	public function execute(){
		if($this->hasExecuted() or $this->isExecuting){
			return false;
		}

		$this->isExecuting = true;
		try{
			return $this->executeInternal();
		}finally{
			$this->isExecuting = false;
		}
	}

	private function executeInternal(){
		if($this->hasExecuted() or !$this->canExecute()){
			return false;
		}

		Server::getInstance()->getPluginManager()->callEvent($ev = new InventoryTransactionEvent($this));
		if($ev->isCancelled() or !$this->canExecute()){
			// Event listeners may change inventory contents or append transactions.
			// Revalidate against the live server state before moving any items.
			foreach($this->inventories as $inventory){
				if($inventory instanceof PlayerInventory){
					$inventory->sendArmorContents($this->getSource());
				}
				$inventory->sendContents($this->getSource());
			}

			return false;
		}

		// Snapshot custom identities before any slot is mutated. The ledger is
		// authoritative; packet/NBT markers supplied by the client are ignored.
		$identityPools = [];
		$identityDestinations = [];
		foreach($this->transactions as $transaction){
			$inventory = $transaction->getInventory();
			$slot = $transaction->getSlot();
			if($inventory instanceof DoubleChestInventory){
				$left = $inventory->getLeftSide();
				$side = $slot < $left->getSize() ? $left : $inventory->getRightSide();
				$sideSlot = $slot < $left->getSize() ? $slot : $slot - $left->getSize();
				$inventory = $side;
				$slot = $sideSlot;
			}
			if(!($inventory instanceof BaseInventory)){
				continue;
			}
			$entry = $inventory->getIdentityLedger()->get($slot);
			$source = $transaction->getSourceItem();
			$target = $transaction->getTargetItem();
			if($entry !== null and $source->getId() === $entry["fallback_id"] and (int) $source->getDamage() === $entry["fallback_meta"]){
				$remaining = ($target->getId() === $entry["fallback_id"] and (int) $target->getDamage() === $entry["fallback_meta"]) ? $target->getCount() : 0;
				$moved = max(0, $source->getCount() - $remaining);
				if($moved > 0){
					$key = $entry["identifier"] . "|" . $entry["fallback_id"] . ":" . $entry["fallback_meta"];
					if(!isset($identityPools[$key])){
						$identityPools[$key] = ["entry" => $entry, "count" => 0];
					}
					$identityPools[$key]["count"] += $moved;
				}
			}
			if($target->getId() !== Item::AIR){
				$sourceCount = ($source->getId() === $target->getId() and $source->getDamage() === $target->getDamage()) ? $source->getCount() : 0;
				$added = max(0, $target->getCount() - $sourceCount);
				if($added > 0){
					$identityDestinations[] = ["inventory" => $inventory, "slot" => $slot, "item" => $target, "added" => $added, "source" => $source];
				}
			}
		}

		// DoubleChestInventory slots are normalized to their real left/right chest inventory before reconciliation.

		// Validate that all custom stack counts can be transferred without
		// confusing a custom stack with an ordinary vanilla fallback stack.
		$destinationTotals = [];
		$resolvedIdentityDestinations = [];
		foreach($identityDestinations as $destination){
			$item = $destination["item"];
			$sourceItem = $destination["source"];
			$ledgerEntry = $destination["inventory"]->getIdentityLedger()->get($destination["slot"]);
			$sourceMatchesLedger = $ledgerEntry !== null and $sourceItem->getId() === $ledgerEntry["fallback_id"] and (int) $sourceItem->getDamage() === $ledgerEntry["fallback_meta"] and $sourceItem->getCount() === $ledgerEntry["count"];
			$targetMatchesLedger = $ledgerEntry !== null and $item->getId() === $ledgerEntry["fallback_id"] and (int) $item->getDamage() === $ledgerEntry["fallback_meta"];
			if($ledgerEntry !== null and !$sourceMatchesLedger){
				foreach($this->inventories as $inventory){
					if($inventory instanceof PlayerInventory){ $inventory->sendContents($this->source); }
				}
				return false;
			}
			$matchingKeys = [];
			foreach($identityPools as $key => $pool){
				$entry = $pool["entry"];
				if($item->getId() !== $entry["fallback_id"] or (int) $item->getDamage() !== $entry["fallback_meta"]){
					continue;
				}
				if($sourceMatchesLedger and $item->getId() === $ledgerEntry["fallback_id"] and (int) $item->getDamage() === $ledgerEntry["fallback_meta"]){
					if($ledgerEntry["identifier"] === $entry["identifier"] and $ledgerEntry["fallback_id"] === $entry["fallback_id"] and $ledgerEntry["fallback_meta"] === $entry["fallback_meta"]){
						$matchingKeys[] = $key;
					}
				}elseif(!$sourceMatchesLedger and $sourceItem->getCount() > 0 and $sourceItem->getId() === $entry["fallback_id"] and (int) $sourceItem->getDamage() === $entry["fallback_meta"]){
					// Never merge a custom stack into an ordinary fallback stack.
					foreach($this->inventories as $inventory){
						if($inventory instanceof PlayerInventory){ $inventory->sendContents($this->source); }
					}
					return false;
				}else{
					$matchingKeys[] = $key;
				}
			}
			if(count($matchingKeys) > 1 or ($sourceMatchesLedger and $targetMatchesLedger and $destination["added"] > 0 and count($matchingKeys) === 0)){
				foreach($this->inventories as $inventory){
					if($inventory instanceof PlayerInventory){ $inventory->sendContents($this->source); }
				}
				return false;
			}
			if(count($matchingKeys) === 1){
				$key = $matchingKeys[0];
				if(!isset($destinationTotals[$key])){ $destinationTotals[$key] = 0; }
				$destinationTotals[$key] += $destination["added"];
				$resolvedIdentityDestinations[] = ["destination" => $destination, "key" => $key];
			}
		}

		foreach($identityPools as $key => $pool){
			if($pool["count"] !== (isset($destinationTotals[$key]) ? $destinationTotals[$key] : 0)){
				foreach($this->inventories as $inventory){
					if($inventory instanceof PlayerInventory){ $inventory->sendContents($this->source); }
				}
				return false;
			}
		}

		$anvilResultTakes = [];
		foreach($this->transactions as $transaction){
			$inventory = $transaction->getInventory();
			if($inventory instanceof AnvilInventory and $transaction->getSlot() === 2 and $transaction->getTargetItem()->getId() === Item::AIR){
				if(!($this->source instanceof Player) or !$inventory->canTakeResult($this->source, $transaction->getSourceItem(), $this->transactions) or !$inventory->chargeResult($this->source)){
					foreach($this->inventories as $syncInventory){
						if($syncInventory instanceof PlayerInventory){ $syncInventory->sendArmorContents($this->source); }
						$syncInventory->sendContents($this->source);
					}
					return false;
				}
				$anvilResultTakes[spl_object_hash($inventory)] = $inventory;
			}
		}

		foreach($this->transactions as $transaction){
			$transaction->getInventory()->setItem($transaction->getSlot(), $transaction->getTargetItem());
		}
		foreach($anvilResultTakes as $anvilInventory){
			$anvilInventory->finishResultTake();
		}

		// Rebuild destination slot entries using the unambiguous pre-transaction source identity.
		foreach($resolvedIdentityDestinations as $resolved){
			$destination = $resolved["destination"];
			$entry = $identityPools[$resolved["key"]]["entry"];
			$item = $destination["item"];
			$destination["inventory"]->getIdentityLedger()->set(
				$destination["slot"],
				$entry["identifier"],
				$entry["fallback_id"],
				$entry["fallback_meta"],
				$item->getCount()
			);
		}

		$this->hasExecuted = true;

		return true;
	}

	public function hasExecuted(){
		return $this->hasExecuted;
	}
}