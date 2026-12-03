<?php

namespace pocketmine\entity;

use pocketmine\event\player\PlayerFishEvent;
use pocketmine\level\format\FullChunk;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\Player;
use pocketmine\item\Item as ItemItem;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentLevelTable;
use pocketmine\network\protocol\EntityEventPacket;
use pocketmine\network\protocol\AddEntityPacket;
use pocketmine\Server;

class FishingHook extends Projectile{
	const NETWORK_ID = 77;

	public $width = 0.25;
	public $length = 0.25;
	public $height = 0.25;

	protected $gravity = 0.1;
	protected $drag = 0.05;

	public $data = 0;
	public $attractTimer = 100;
	public $coughtTimer = 0;
	public $damageRod = false;
	private $lureLevel = 0;
	private $luckLevel = 0;

	public function initEntity(){
		parent::initEntity();

		if(isset($this->namedtag->Data)){
			$this->data = $this->namedtag["Data"];
		}

		// $this->setDataProperty(FallingSand::DATA_BLOCK_INFO, self::DATA_TYPE_INT, $this->getData());
	}

	public function __construct(FullChunk $chunk, CompoundTag $nbt, Entity $shootingEntity = null){
		parent::__construct($chunk, $nbt, $shootingEntity);
		if($shootingEntity instanceof Player){
			$rod = $shootingEntity->getInventory()->getItemInHand();
			$this->lureLevel = $rod->getEnchantmentLevel(Enchantment::TYPE_FISHING_LURE);
			$this->luckLevel = $rod->getEnchantmentLevel(Enchantment::TYPE_FISHING_FORTUNE);
			$this->attractTimer = max(20, mt_rand(100, 600) - 100 * $this->lureLevel);
		}
	}

	public function setData($id){
		$this->data = $id;
	}

	public function getData(){
		return $this->data;
	}

	public function onUpdate($currentTick){
		if($this->closed){
			return false;
		}

		$this->timings->startTiming();

		$hasUpdate = parent::onUpdate($currentTick);

		if($this->isCollidedVertically && $this->isInsideOfWater()){
			$this->motionX = 0;
			$this->motionY += 0.01;
			$this->motionZ = 0;
			$this->motionChanged = true;
			$hasUpdate = true;
		}elseif($this->isCollided && $this->keepMovement === true){
			$this->motionX = 0;
			$this->motionY = 0;
			$this->motionZ = 0;
			$this->motionChanged = true;
			$this->keepMovement = false;
			$hasUpdate = true;
		}
		if($this->attractTimer === 0 && mt_rand(0, 100) <= 30){ // chance, that a fish bites
			$this->coughtTimer = mt_rand(5, 10) * 20; // random delay to catch fish
			$this->attractTimer = max(20, mt_rand(100, 600) - 100 * $this->lureLevel); // Lure reduces the wait by five seconds per level
			$this->attractFish();
			if($this->shootingEntity instanceof Player) $this->shootingEntity->sendTip("A fish bites!");
		}elseif($this->attractTimer > 0){
			$this->attractTimer--;
		}
		if($this->coughtTimer > 0){
			$this->coughtTimer--;
			$this->fishBites();
		}

		$this->timings->stopTiming();

		return $hasUpdate;
	}

	public function fishBites(){
		if($this->shootingEntity instanceof Player){
			$pk = new EntityEventPacket();
			$pk->eid = $this->shootingEntity->getId();//$this or $this->shootingEntity
			$pk->event = EntityEventPacket::FISH_HOOK_HOOK;
			Server::broadcastPacket($this->shootingEntity->hasSpawned, $pk);
		}
	}

	public function attractFish(){
		if($this->shootingEntity instanceof Player){
			$pk = new EntityEventPacket();
			$pk->eid = $this->shootingEntity->getId();//$this or $this->shootingEntity
			$pk->event = EntityEventPacket::FISH_HOOK_BUBBLE;
			Server::broadcastPacket($this->shootingEntity->hasSpawned, $pk);
		}
	}

	private function chooseWeightedLoot(array $entries){
		$total = 0;
		foreach($entries as $entry){ $total += $entry[3]; }
		if($total <= 0){ return ItemItem::get(ItemItem::AIR, null, 0); }
		$roll = mt_rand(1, $total);
		foreach($entries as $entry){
			$roll -= $entry[3];
			if($roll <= 0){ return ItemItem::get($entry[0], $entry[1], $entry[2]); }
		}
		return ItemItem::get(ItemItem::AIR, null, 0);
	}

	private function addRandomTreasureEnchantment(ItemItem $item){
		$possible = EnchantmentLevelTable::getPossibleEnchantments($item, 30);
		if(count($possible) > 0){
			$enchantment = clone $possible[array_rand($possible)];
			$enchantment->setLevel(mt_rand(1, Enchantment::getEnchantMaxLevel($enchantment->getId())));
			$item->addEnchantment($enchantment);
		}
		return $item;
	}
	private function createFishingTreasureBook(){
		$book = ItemItem::get(ItemItem::ENCHANTED_BOOK, 0);
		$possible = EnchantmentLevelTable::getPossibleEnchantments(ItemItem::get(ItemItem::BOOK, 0), 30);
		if(count($possible) > 0){
			$enchantment = clone $possible[array_rand($possible)];
			$enchantment->setLevel(mt_rand(1, Enchantment::getEnchantMaxLevel($enchantment->getId())));
			$book->addEnchantment($enchantment);
		}
		return $book;
	}

	private function getFishingLoot(){
		$junkWeight = max(1, 10 - 2 * $this->luckLevel);
		$treasureWeight = 5 + 2 * $this->luckLevel;
		$fishWeight = max(1, 85 - $this->luckLevel);
		$category = mt_rand(1, $junkWeight + $treasureWeight + $fishWeight);
		if($category <= $junkWeight){
			$junk = $this->chooseWeightedLoot([
				[ItemItem::LEATHER_BOOTS, 0, 1, 10], [ItemItem::LEATHER, 0, 1, 10],
				[ItemItem::BONE, 0, 1, 10], [ItemItem::POTION, 0, 1, 10],
				[ItemItem::STRING, 0, 1, 5], [ItemItem::FISHING_ROD, 0, 1, 2],
				[ItemItem::BOWL, 0, 1, 10], [ItemItem::STICK, 0, 1, 5],
				[ItemItem::DYE, 0, 1, 10], [131, 0, 1, 10], [ItemItem::ROTTEN_FLESH, 0, 1, 10]
			]);
			if($junk->getId() === ItemItem::LEATHER_BOOTS){ $junk->setDamage(mt_rand(0, 58)); }
			if($junk->getId() === ItemItem::FISHING_ROD){ $junk->setDamage(mt_rand(0, 58)); }
			return $junk;
		}elseif($category <= $junkWeight + $treasureWeight){
			$treasure = $this->chooseWeightedLoot([[111, 0, 1, 1], [ItemItem::SADDLE, 0, 1, 1], [ItemItem::BOW, 0, 1, 1], [ItemItem::FISHING_ROD, 0, 1, 1], [ItemItem::ENCHANTED_BOOK, 0, 1, 1]]);
			if($treasure->getId() === ItemItem::ENCHANTED_BOOK){ return $this->createFishingTreasureBook(); }
			if($treasure->getId() === ItemItem::BOW){
				$treasure->setDamage(mt_rand(0, 96));
				return $this->addRandomTreasureEnchantment($treasure);
			}
			if($treasure->getId() === ItemItem::FISHING_ROD){ $treasure->setDamage(mt_rand(0, 16)); }
			return $treasure;
		}
		return $this->chooseWeightedLoot([[ItemItem::RAW_FISH, 0, 1, 60], [ItemItem::RAW_SALMON, 0, 1, 25], [ItemItem::CLOWN_FISH, 0, 1, 2], [ItemItem::PUFFER_FISH, 0, 1, 13]]);
	}

	public function reelLine(){
		$this->damageRod = false;
		if($this->shootingEntity instanceof Player and $this->coughtTimer > 0){
			$item = $this->getFishingLoot();
			$this->getLevel()->getServer()->getPluginManager()->callEvent($ev = new PlayerFishEvent($this->shootingEntity, $item, $this));
			if(!$ev->isCancelled()){
				foreach($this->shootingEntity->getInventory()->addItem($item) as $leftover){
					$this->getLevel()->dropItem($this->shootingEntity->add(0, 1, 0), $leftover);
				}
				$this->shootingEntity->addExperience(mt_rand(1, 6));
				$this->damageRod = true;
			}
		}
		if($this->shootingEntity instanceof Player){ $this->shootingEntity->unlinkHookFromPlayer(); }
		if(!$this->closed){ $this->kill(); $this->close(); }
		return $this->damageRod;
	}

	public function spawnTo(Player $player){
		$pk = new AddEntityPacket();
		$pk->eid = $this->getId();
		$pk->type = FishingHook::NETWORK_ID;
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->speedX = $this->motionX;
		$pk->speedY = $this->motionY;
		$pk->speedZ = $this->motionZ;
		$pk->yaw = $this->yaw;
		$pk->pitch = $this->pitch;
		$pk->metadata = $this->dataProperties;
		$player->dataPacket($pk);

		parent::spawnTo($player);
	}
}
