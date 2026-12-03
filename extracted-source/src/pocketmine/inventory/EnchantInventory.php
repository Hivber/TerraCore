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

use pocketmine\item\Dye;
use pocketmine\item\EnchantedBook;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentEntry;
use pocketmine\item\enchantment\EnchantmentLevelTable;
use pocketmine\item\enchantment\EnchantmentList;
use pocketmine\item\Item;
use pocketmine\level\Level;
use pocketmine\math\Vector3;
use pocketmine\network\protocol\CraftingDataPacket;
use pocketmine\Player;
use pocketmine\Server;
use pocketmine\tile\EnchantTable;

class EnchantInventory extends ContainerInventory{
	private $bookshelfAmount = 0;

	private $levels = [];
	/** @var EnchantmentEntry[] */
	private $entries = null;

	public function __construct(EnchantTable $tile){
		parent::__construct($tile, InventoryType::get(InventoryType::ENCHANT_TABLE));
	}

	/**
	 * @return EnchantTable
	 */
	public function getHolder(){
		return $this->holder;
	}

	public function onOpen(Player $who){
		parent::onOpen($who);
		if($this->levels == null){
			$this->bookshelfAmount = $this->countBookshelf();

			if($this->bookshelfAmount < 0){
				$this->bookshelfAmount = 0;
			}

			if($this->bookshelfAmount > 15){
				$this->bookshelfAmount = 15;
			}

			$base = mt_rand(1, 8) + ($this->bookshelfAmount / 2) + mt_rand(0, $this->bookshelfAmount);
			$this->levels = [
				0 => max($base / 3, 1),
				1 => (($base * 2) / 3 + 1),
				2 => max($base, $this->bookshelfAmount * 2)
			];
		}
	}

	private function randomFloat($min = 0, $max = 1){
		return $min + mt_rand() / mt_getrandmax() * ($max - $min);
	}

	public function onSlotChange($index, $before){
		parent::onSlotChange($index, $before);

		if($index == 0){
			$item = $this->getItem(0);
			if($item->getId() === Item::AIR or $item->hasEnchantments()){
				$this->entries = null;
			}elseif(!$before->deepEquals($item, true, true, true)){
				$this->entries = null;
				//before enchant
				if($this->entries == null){
					$enchantAbility = Enchantment::getEnchantAbility($item);
					$this->entries = [];
					for($i = 0; $i < 3; $i++){
						$result = [];

						$level = $this->levels[$i];
						$k = $level + mt_rand(0, round(round($enchantAbility / 4) * 2)) + 1;
						$bonus = ($this->randomFloat() + $this->randomFloat() - 1) * 0.15 + 1;
						$modifiedLevel = ($k * (1 + $bonus) + 0.5);

						$possible = EnchantmentLevelTable::getPossibleEnchantments($item, $modifiedLevel);
						$weights = [];
						$total = 0;

						for($j = 0; $j < count($possible); $j++){
							$id = $possible[$j]->getId();
							$weight = Enchantment::getEnchantWeight($id);
							$weights[$j] = $weight;
							$total += $weight;
						}

						if($total <= 0){ break; }
						$v = mt_rand(1, $total);

						$sum = 0;
						for($key = 0; $key < count($weights); ++$key){
							$sum += $weights[$key];
							if($sum >= $v){
								$key++;
								break;
							}
						}
						$key--;

						if(!isset($possible[$key])) return;
						$enchantment = $possible[$key];
						$result[] = $enchantment;
						unset($possible[$key]);

						//Extra enchantment
						while(count($possible) > 0){
							$modifiedLevel = round($modifiedLevel / 2);
							$v = mt_rand(0, 51);
							if($v <= ($modifiedLevel + 1)){

								$possible = $this->removeConflictEnchantment($enchantment, $possible);

								$weights = [];
								$total = 0;

								for($j = 0; $j < count($possible); $j++){
									$id = $possible[$j]->getId();
									$weight = Enchantment::getEnchantWeight($id);
									$weights[$j] = $weight;
									$total += $weight;
								}

								if($total <= 0){ break; }
								$v = mt_rand(1, $total);
								$sum = 0;
								for($key = 0; $key < count($weights); ++$key){
									$sum += $weights[$key];
									if($sum >= $v){
										$key++;
										break;
									}
								}
								$key--;

								$enchantment = $possible[$key];
								$result[] = $enchantment;
								unset($possible[$key]);
							}else{
								break;
							}
						}

						$this->entries[$i] = new EnchantmentEntry($result, $level, Enchantment::generateName());
					}

					$this->sendEnchantmentList();
				}
			}
		}
	}

	public function onClose(Player $who){
		parent::onClose($who);

		$level = $this->getHolder()->getLevel();
		for($i = 0; $i < 2; ++$i){
			if($level instanceof Level) $level->dropItem($this->getHolder()->add(0.5, 0.5, 0.5), $this->getItem($i));
			$this->clear($i);
		}

		if(count($this->getViewers()) == 0){
			$this->levels = null;
			$this->entries = null;
			$this->bookshelfAmount = 0;
		}
	}

	/**
	 * @param Enchantment[] $ent1
	 * @param Enchantment[] $ent2
	 *
	 * @return bool
	 */
	public function checkEnts(array $ent1, array $ent2){
		if(count($ent1) !== count($ent2)){
			return false;
		}
		$matched = [];
		foreach($ent1 as $enchantment){
			$found = false;
			foreach($ent2 as $index => $expected){
				if(!isset($matched[$index]) and $enchantment->getId() === $expected->getId() and $enchantment->getLevel() === $expected->getLevel()){
					$matched[$index] = true;
					$found = true;
					break;
				}
			}
			if(!$found){
				return false;
			}
		}
		return count($matched) === count($ent2);
	}

	public function onEnchant(Player $who, Item $before, Item $after){
		$result = ($before->getId() === Item::BOOK) ? new EnchantedBook() : clone $before;
		if($before->hasEnchantments() or !$after->hasEnchantments() or $after->getId() !== $result->getId() or $this->levels === null or $this->entries === null){
			return;
		}
		if(!$this->getItem(0)->deepEquals($before, true, true, true)){
			return;
		}
		$enchantments = $after->getEnchantments();
		for($i = 0; $i < 3; ++$i){
			if(!isset($this->entries[$i]) or !$this->checkEnts($enchantments, $this->entries[$i]->getEnchantments())){
				continue;
			}
			$lapis = $this->getItem(1);
			$level = $who->getExpLevel();
			$cost = $this->entries[$i]->getCost();
			if(!$who->isCreative()){
				if($lapis->getId() !== Item::DYE or $lapis->getDamage() !== Dye::BLUE or $lapis->getCount() < ($i + 1) or $level < $cost){
					return;
				}
			}
			foreach($enchantments as $enchantment){
				$result->addEnchantment($enchantment);
			}
			if(!$who->isCreative() and !$who->setExpLevel($level - $i - 1)){
				return;
			}
			$this->setItem(0, $result);
			if($before->getId() === Item::BOOK and $before->getCount() > 1){
				$remainingBooks = clone $before;
				$remainingBooks->setCount($before->getCount() - 1);
				foreach($who->getInventory()->addItem($remainingBooks) as $leftover){
					$who->getLevel()->dropItem($who->add(0, 1, 0), $leftover);
				}
			}
			if(!$who->isCreative()){
				$lapis->setCount($lapis->getCount() - $i - 1);
				if($lapis->getCount() <= 0){ $this->clear(1); }else{ $this->setItem(1, $lapis); }
			}
			return;
		}
	}

	public function countBookshelf(){
		$holder = $this->getHolder();
		$level = $holder->getLevel();
		if(!$level instanceof Level){
			return 0;
		}
		$x = (int) $holder->x;
		$y = (int) $holder->y;
		$z = (int) $holder->z;
		$count = 0;
		for($layer = 0; $layer <= 1; ++$layer){
			$yy = $y + $layer;
			for($offset = -1; $offset <= 1; ++$offset){
				$positions = [
					[$x - 2, $z + $offset, $x - 1, $z + $offset],
					[$x + 2, $z + $offset, $x + 1, $z + $offset],
					[$x + $offset, $z - 2, $x + $offset, $z - 1],
					[$x + $offset, $z + 2, $x + $offset, $z + 1]
				];
				foreach($positions as $position){
					$shelf = $level->getBlock(new Vector3($position[0], $yy, $position[1]));
					$gap = $level->getBlock(new Vector3($position[2], $yy, $position[3]));
					if($shelf->getId() === Item::BOOKSHELF and $gap->getId() === Item::AIR){
						++$count;
					}
				}
			}
			foreach([-1, 1] as $signX){
				foreach([-1, 1] as $signZ){
					$shelf = $level->getBlock(new Vector3($x + (2 * $signX), $yy, $z + (2 * $signZ)));
					$gap = $level->getBlock(new Vector3($x + $signX, $yy, $z + $signZ));
					if($shelf->getId() === Item::BOOKSHELF and $gap->getId() === Item::AIR){ ++$count; }
				}
			}
		}
		return min(15, $count);
	}

	public function sendEnchantmentList(){
		$pk = new CraftingDataPacket();
		if($this->entries != null and $this->levels != null){
			$list = new EnchantmentList(count($this->entries));
			for($i = 0; $i < count($this->entries); $i++){
				$list->setSlot($i, $this->entries[$i]);
			}
			$pk->addEnchantList($list);
		}

		Server::getInstance()->broadcastPacket($this->getViewers(), $pk);
	}

	/**
	 * @param Enchantment   $enchantment
	 * @param Enchantment[] $enchantments
	 * @return Enchantment[]
	 */
	public function removeConflictEnchantment(Enchantment $enchantment, array $enchantments){
		foreach($enchantments as $key => $existing){
			$id = $existing->getId();
			$newId = $enchantment->getId();
			$conflict = $id === $newId;
			if($id >= 0 and $id <= 4 and $newId >= 0 and $newId <= 4){ $conflict = true; }
			if($id >= 9 and $id <= 11 and $newId >= 9 and $newId <= 11){ $conflict = true; }
			if(($id === Enchantment::TYPE_MINING_SILK_TOUCH and $newId === Enchantment::TYPE_MINING_FORTUNE) or ($id === Enchantment::TYPE_MINING_FORTUNE and $newId === Enchantment::TYPE_MINING_SILK_TOUCH)){ $conflict = true; }
			if($conflict){ unset($enchantments[$key]); }
		}
		return array_values($enchantments);
	}
}
