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

use pocketmine\level\Position;
use pocketmine\item\Item;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\Player;

class AnvilInventory extends ContainerInventory{
	private $updatingResult = false;
	private $resultCost = 0;
	private $inputSnapshot = [];
	private $pendingInputSnapshot = null;
	private $renameText = null;

	public function __construct(Position $pos){
		parent::__construct(new FakeBlockMenu($this, $pos), InventoryType::get(InventoryType::ANVIL));
	}

	/** @return FakeBlockMenu */
	public function getHolder(){
		return $this->holder;
	}

	public function onSlotChange($index, $before){
		parent::onSlotChange($index, $before);
		if(($index === 0 or $index === 1) and !$this->updatingResult){
			$this->renameText = null;
			$this->updateResult();
		}
	}

	public function setRenameText(string $name){
		$name = mb_substr($name, 0, 30, 'UTF-8');
		$this->renameText = $name;
		$this->updateResult();
	}

	private function getPriorRepairCost(Item $item){
		$tag = $item->getNamedTag();
		if($tag !== null and isset($tag->RepairCost)){
			return max(0, (int) $tag->RepairCost->getValue());
		}
		return 0;
	}
	private function getRepairMaterialId(Item $item){
		$id = $item->getId();
		if($id >= 298 and $id <= 301){ return Item::LEATHER; }
		if(($id >= 302 and $id <= 309) or in_array($id, [256, 257, 258, 267, 292], true)){ return Item::IRON_INGOT; }
		if(($id >= 310 and $id <= 313) or in_array($id, [276, 277, 278, 279, 293], true)){ return Item::DIAMOND; }
		if(($id >= 314 and $id <= 317) or in_array($id, [283, 284, 285, 286, 294], true)){ return Item::GOLD_INGOT; }
		if(in_array($id, [268, 269, 270, 271, 290], true)){ return Item::WOODEN_PLANKS; }
		if(in_array($id, [272, 273, 274, 275, 291], true)){ return Item::COBBLESTONE; }
		return -1;
	}

	private function getEnchantmentSlot(Item $item){
		if($item->isHelmet()){ return Enchantment::SLOT_HEAD; }
		if($item->isChestplate()){ return Enchantment::SLOT_TORSO; }
		if($item->isLeggings()){ return Enchantment::SLOT_LEGS; }
		if($item->isBoots()){ return Enchantment::SLOT_FEET; }
		if($item->isSword()){ return Enchantment::SLOT_SWORD; }
		if($item->getId() === Item::BOW){ return Enchantment::SLOT_BOW; }
		if($item->getId() === Item::FISHING_ROD){ return Enchantment::SLOT_FISHING_ROD; }
		if($item->isPickaxe()){ return Enchantment::SLOT_PICKAXE; }
		if($item->isShovel()){ return Enchantment::SLOT_SHOVEL; }
		if($item->isAxe()){ return Enchantment::SLOT_AXE; }
		if($item->isHoe()){ return Enchantment::SLOT_HOE; }
		if($item->isTool()){ return Enchantment::SLOT_TOOL | Enchantment::SLOT_DIG; }
		return Enchantment::SLOT_NONE;
	}

	private function canApplyEnchantment(Item $item, Enchantment $enchantment){
		if($item->getId() === Item::BOOK or $item->getId() === Item::ENCHANTED_BOOK){ return true; }
		$slot = $this->getEnchantmentSlot($item);
		return $slot !== Enchantment::SLOT_NONE and $enchantment->hasSlot($slot);
	}

	private function areEnchantmentsCompatible(Enchantment $a, Enchantment $b){
		$aid = $a->getId();
		$bid = $b->getId();
		if($aid === $bid){ return true; }
		if($aid >= 0 and $aid <= 4 and $bid >= 0 and $bid <= 4){ return false; }
		if($aid >= 9 and $aid <= 11 and $bid >= 9 and $bid <= 11){ return false; }
		if(($aid === Enchantment::TYPE_MINING_SILK_TOUCH and $bid === Enchantment::TYPE_MINING_FORTUNE) or ($aid === Enchantment::TYPE_MINING_FORTUNE and $bid === Enchantment::TYPE_MINING_SILK_TOUCH)){ return false; }
		return true;
	}

	private function calculateResult(){
		$base = $this->getItem(0);
		$addition = $this->getItem(1);
		$this->resultCost = 0;
		$this->inputSnapshot = [clone $base, clone $addition];
		if($base->getId() === Item::AIR){ return null; }
		$baseMax = $base->getMaxDurability();
		$isBookAddition = $addition->getId() === Item::ENCHANTED_BOOK;
		$isBookBase = $base->getId() === Item::ENCHANTED_BOOK;
		$isBookConversion = $base->getId() === Item::BOOK and $isBookAddition;
		$sameItemRepair = $addition->getId() === $base->getId() and $baseMax !== false and $baseMax > 0;
		$materialRepair = $addition->getId() !== Item::AIR and $baseMax !== false and $baseMax > 0 and $addition->getId() === $this->getRepairMaterialId($base);
		$renameChanged = $this->renameText !== null and $this->renameText !== $base->getCustomName();
		if($addition->getId() !== Item::AIR and !$isBookAddition and !$sameItemRepair and !$materialRepair){ return null; }
		if($addition->getId() === Item::AIR and !$renameChanged){ return null; }
		if($isBookBase and $addition->getId() !== Item::ENCHANTED_BOOK){ return null; }
		$result = $isBookConversion ? Item::get(Item::ENCHANTED_BOOK, 0) : clone $base;
		$changed = $isBookConversion;
		if($sameItemRepair){
			$max = (int) $baseMax;
			$remaining = max(0, $max - (int) $base->getDamage()) + max(0, $max - (int) $addition->getDamage()) + (int) floor($max * 0.12);
			$newDamage = max(0, $max - min($max, $remaining));
			if($newDamage < (int) $base->getDamage()){ $result->setDamage($newDamage); $changed = true; $this->resultCost += 2; }
		}
		if($materialRepair){
			$repair = max(1, (int) floor(((int) $baseMax) / 4));
			$newDamage = max(0, (int) $base->getDamage() - $repair);
			if($newDamage < (int) $base->getDamage()){ $result->setDamage($newDamage); $changed = true; $this->resultCost += 1; }
		}
		if($isBookAddition or $isBookBase or $sameItemRepair){
			foreach($addition->getEnchantments() as $incoming){
				if(!$this->canApplyEnchantment($result, $incoming)){ continue; }
				$existing = $result->getEnchantment($incoming->getId());
				if($existing !== null){
					$newLevel = ($existing->getLevel() === $incoming->getLevel()) ? min(Enchantment::getEnchantMaxLevel($incoming->getId()), $existing->getLevel() + 1) : max($existing->getLevel(), $incoming->getLevel());
					if($newLevel <= $existing->getLevel()){ continue; }
				}else{
					$compatible = true;
					foreach($result->getEnchantments() as $current){
						if(!$this->areEnchantmentsCompatible($current, $incoming)){ $compatible = false; break; }
					}
					if(!$compatible){ continue; }
					$newLevel = min(Enchantment::getEnchantMaxLevel($incoming->getId()), $incoming->getLevel());
				}
				$merged = clone $incoming;
				$merged->setLevel($newLevel);
				$result->addEnchantment($merged);
				$rarityCost = [1, 2, 4, 8];
				$unitCost = isset($rarityCost[$incoming->getRarity()]) ? $rarityCost[$incoming->getRarity()] : 1;
				if($isBookAddition){ $unitCost = max(1, (int) ceil($unitCost / 2)); }
				$this->resultCost += $unitCost * max(1, $incoming->getLevel());
				$changed = true;
			}
		}
		if($renameChanged){ if($this->renameText === ''){ $result->clearCustomName(); }else{ $result->setCustomName($this->renameText); } $this->resultCost += 1; $changed = true; }
		if(!$changed){ return null; }
		$priorRepairCost = max($this->getPriorRepairCost($base), $this->getPriorRepairCost($addition));
		$this->resultCost += $priorRepairCost;
		$repairTag = $result->getNamedTag();
		if(!($repairTag instanceof CompoundTag)){ $repairTag = new CompoundTag("", []); }
		$repairTag->RepairCost = new IntTag("RepairCost", ($priorRepairCost * 2) + 1);
		$result->setNamedTag($repairTag);
		if($this->resultCost < 1){ $this->resultCost = 1; }
		return $result;
	}

	private function updateResult(){
		if($this->updatingResult){ return; }
		$this->updatingResult = true;
		$result = $this->calculateResult();
		if($result instanceof Item){ $this->setItem(2, $result); }else{ $this->clear(2); }
		$this->updatingResult = false;
	}

	public function canTakeResult(Player $who, Item $source, array $transactions){
		$this->pendingInputSnapshot = null;
		$result = $this->getItem(2);
		if($result->getId() === Item::AIR or !$source->deepEquals($result, true, true, true)){ return false; }
		if(!$who->isCreative() and ($this->resultCost > 39 or $who->getExpLevel() < $this->resultCost)){ return false; }
		$snapshots = [];
		foreach([0, 1] as $slot){
			$snapshot = isset($this->inputSnapshot[$slot]) ? clone $this->inputSnapshot[$slot] : Item::get(Item::AIR, null, 0);
			$snapshots[$slot] = clone $snapshot;
			$expected = clone $snapshot;
			if($expected->getId() !== Item::AIR){ $expected->setCount($expected->getCount() - 1); if($expected->getCount() <= 0){ $expected = Item::get(Item::AIR, null, 0); } }
			foreach($transactions as $transaction){
				if($transaction->getInventory() === $this and $transaction->getSlot() === $slot){
					if(!$transaction->getSourceItem()->deepEquals($snapshot, true, true, true) or !$transaction->getTargetItem()->deepEquals($expected, true, true, true)){ return false; }
				}
			}
		}
		$this->pendingInputSnapshot = $snapshots;
		return true;
	}

	public function chargeResult(Player $who){
		if($who->isCreative()){ return true; }
		if(!$who->setExpLevel($who->getExpLevel() - $this->resultCost)){
			$this->pendingInputSnapshot = null;
			return false;
		}
		return true;
	}

	public function finishResultTake(){
		$snapshots = $this->pendingInputSnapshot !== null ? $this->pendingInputSnapshot : $this->inputSnapshot;
		for($slot = 0; $slot < 2; ++$slot){
			$snapshot = isset($snapshots[$slot]) ? $snapshots[$slot] : Item::get(Item::AIR, null, 0);
			$current = $this->getItem($slot);
			if($current->deepEquals($snapshot, true, true, true) and $current->getId() !== Item::AIR){
				$current->setCount($current->getCount() - 1);
				if($current->getCount() <= 0){ $this->clear($slot); }else{ $this->setItem($slot, $current); }
			}
		}
		$this->pendingInputSnapshot = null;
		$this->renameText = null;
		$this->updateResult();
	}

	public function onClose(Player $who){
		$who->updateExperience();
		parent::onClose($who);
		$level = $this->getHolder()->getLevel();
		$position = $this->getHolder()->add(0.5, 0.5, 0.5);
		for($slot = 0; $slot < 2; ++$slot){
			$item = $this->getItem($slot);
			if($item->getId() !== Item::AIR){ $level->dropItem($position, $item); }
			$this->clear($slot);
		}
		$this->clear(2);
	}
}
