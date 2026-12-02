<?php

/**
 * All the Tile classes and related classes
 */
namespace pocketmine\tile;

use pocketmine\event\Timings;
use pocketmine\level\format\Chunk;
use pocketmine\level\format\FullChunk;
use pocketmine\level\Level;
use pocketmine\level\Position;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\utils\ChunkException;

abstract class Tile extends Position{
	const SIGN = "Sign";
	const CHEST = "Chest";
	const FURNACE = "Furnace";
	const FLOWER_POT = "FlowerPot";
	const MOB_SPAWNER = "MobSpawner";
	const SKULL = "Skull";
	const BREWING_STAND = "BrewingStand";
	const ENCHANT_TABLE = "EnchantTable";
	const ITEM_FRAME = "ItemFrame";
	const DISPENSER = "Dispenser";
	const DROPPER = "Dropper";
	const DAY_LIGHT_DETECTOR = "DLDetector";
	const CAULDRON = "Cauldron";
	const HOPPER = "Hopper";

	public static $tileCount = 1;

	private static $knownTiles = [];
	private static $shortNames = [];

	/** @var Chunk */
	public $chunk;
	public $name;
	public $id;
	public $x;
	public $y;
	public $z;
	public $attach;
	public $metadata;
	public $closed = false;
	public $namedtag;
	protected $lastUpdate;
	protected $server;
	protected $timings;

	/** @var \pocketmine\event\TimingsHandler */
	public $tickTimer;

	/**
	 * @param string    $type
	 * @param FullChunk $chunk
	 * @param CompoundTag  $nbt
	 * @param           $args
	 *
	 * @return Tile
	 */
	public static function createTile($type, FullChunk $chunk, CompoundTag $nbt, ...$args){
		if(isset(self::$knownTiles[$type])){
			$class = self::$knownTiles[$type];
			return new $class($chunk, $nbt, ...$args);
		}

		return null;
	}

	/**
	 * @param $className
	 *
	 * @return bool
	 */
	public static function registerTile($className){
		$class = new \ReflectionClass($className);
		if(is_a($className, Tile::class, true) and !$class->isAbstract()){
			self::$knownTiles[$class->getShortName()] = $className;
			self::$shortNames[$className] = $class->getShortName();
			return true;
		}

		return false;
	}

	/**
	 * Returns the short save name
	 *
	 * @return string
	 */
	public function getSaveId(){
		return self::$shortNames[static::class];
	}

	public function __construct(FullChunk $chunk, CompoundTag $nbt){
		if($chunk === null or $chunk->getProvider() === null){
			throw new ChunkException("Invalid garbage Chunk given to Tile");
		}

		$this->timings = Timings::getTileEntityTimings($this);

		$this->server = $chunk->getProvider()->getLevel()->getServer();
		$this->chunk = $chunk;
		$this->setLevel($chunk->getProvider()->getLevel());
		$this->namedtag = $nbt;
		$this->name = "";
		$this->lastUpdate = microtime(true);
		$this->id = Tile::$tileCount++;
		$this->x = (int) $this->namedtag["x"];
		$this->y = (int) $this->namedtag["y"];
		$this->z = (int) $this->namedtag["z"];

		$this->chunk->addTile($this);
		$this->getLevel()->addTile($this);
		$this->tickTimer = Timings::getTileEntityTimings($this);
	}

	public function getId(){
		return $this->id;
	}

	/** Restores the server-owned inventory identity ledger after the tile's items are loaded. */
	protected function restoreInventoryIdentityLedger(){
		if(!isset($this->inventory) or !($this->inventory instanceof \\pocketmine\\inventory\\BaseInventory)){
			return;
		}
		if(!isset($this->namedtag->TerraCoreInventoryIdentityLedger) or !($this->namedtag->TerraCoreInventoryIdentityLedger instanceof ListTag)){
			return;
		}
		$entries = [];
		foreach($this->namedtag->TerraCoreInventoryIdentityLedger as $entry){
			if($entry instanceof CompoundTag and isset($entry->Slot) and isset($entry->Identifier) and isset($entry->FallbackId) and isset($entry->FallbackMeta) and isset($entry->Count)){
				$entries[] = [
					"slot" => (int) $entry["Slot"],
					"identifier" => (string) $entry["Identifier"],
					"fallback_id" => (int) $entry["FallbackId"],
					"fallback_meta" => (int) $entry["FallbackMeta"],
					"count" => (int) $entry["Count"]
				];
			}
		}
		$this->inventory->restoreIdentityLedger($entries);
	}

	/** Persists the logical identities separately from legacy item NBT. */
	protected function saveInventoryIdentityLedger(){
		if(!isset($this->inventory) or !($this->inventory instanceof \\pocketmine\\inventory\\BaseInventory)){
			return;
		}
		$this->namedtag->TerraCoreInventoryIdentityLedger = new ListTag("TerraCoreInventoryIdentityLedger", []);
		$this->namedtag->TerraCoreInventoryIdentityLedger->setTagType(NBT::TAG_Compound);
		foreach($this->inventory->getIdentityLedger()->toArray() as $entry){
			$this->namedtag->TerraCoreInventoryIdentityLedger[] = new CompoundTag("", [
				new IntTag("Slot", $entry["slot"]),
				new StringTag("Identifier", $entry["identifier"]),
				new IntTag("FallbackId", $entry["fallback_id"]),
				new IntTag("FallbackMeta", $entry["fallback_meta"]),
				new IntTag("Count", $entry["count"])
			]);
		}
	}

	public function saveNBT(){
		$this->namedtag->id = new StringTag("id", $this->getSaveId());
		$this->namedtag->x = new IntTag("x", $this->x);
		$this->namedtag->y = new IntTag("y", $this->y);
		$this->namedtag->z = new IntTag("z", $this->z);
	}

	/**
	 * @return \pocketmine\block\Block
	 */
	public function getBlock(){
		return $this->level->getBlock($this);
	}

	public function onUpdate(){
		return false;
	}

	public final function scheduleUpdate(){
		$this->level->updateTiles[$this->id] = $this;
	}

	public function __destruct(){
		$this->close();
	}

	public function close(){
		if(!$this->closed){
			$this->closed = true;
			unset($this->level->updateTiles[$this->id]);
			if($this->chunk instanceof FullChunk){
				$this->chunk->removeTile($this);
			}
			if(($level = $this->getLevel()) instanceof Level){
				$level->removeTile($this);
			}
			$this->level = null;
		}
	}

	public function getName() : string{
		return $this->name;
	}

}
