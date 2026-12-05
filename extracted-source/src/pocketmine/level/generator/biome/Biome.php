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

namespace pocketmine\level\generator\biome;

use pocketmine\block\Block;
use pocketmine\level\ChunkManager;
use pocketmine\level\Level;
use pocketmine\level\SimpleChunkManager;
use pocketmine\level\generator\populator\Tree;
use pocketmine\level\generator\normal\biome\SwampBiome;
use pocketmine\level\generator\normal\biome\DesertBiome;
use pocketmine\level\generator\normal\biome\ForestBiome;
use pocketmine\level\generator\normal\biome\IcePlainsBiome;
use pocketmine\level\generator\normal\biome\MountainsBiome;
use pocketmine\level\generator\normal\biome\OceanBiome;
use pocketmine\level\generator\normal\biome\PlainBiome;
use pocketmine\level\generator\normal\biome\RiverBiome;
use pocketmine\level\generator\normal\biome\SmallMountainsBiome;
use pocketmine\level\generator\normal\biome\TaigaBiome;
use pocketmine\level\generator\normal\biome\RealisticBiome;
use pocketmine\block\Sapling;
use pocketmine\level\generator\hell\HellBiome;
use pocketmine\level\generator\ender\EnderBiome;
use pocketmine\level\generator\populator\Populator;
use pocketmine\utils\Random;

use pocketmine\level\generator\populator\Flower;

abstract class Biome{

	const OCEAN = 0;
	const PLAINS = 1;
	const DESERT = 2;
	const MOUNTAINS = 3;
	const FOREST = 4;
	const TAIGA = 5;
	const SWAMP = 6;
	const RIVER = 7;

	const HELL = 8;
	const END = 9;

	const ICE_PLAINS = 12;


	const SMALL_MOUNTAINS = 20;


	const BIRCH_FOREST = 27;
	const FROZEN_OCEAN = 10;
	const FROZEN_RIVER = 11;
	const ICE_MOUNTAINS = 13;
	const MUSHROOM_ISLAND = 14;
	const MUSHROOM_SHORE = 15;
	const BEACH = 16;
	const DESERT_HILLS = 17;
	const FOREST_HILLS = 18;
	const TAIGA_HILLS = 19;
	const EXTREME_HILLS_EDGE = 40;
	const JUNGLE = 21;
	const JUNGLE_HILLS = 22;
	const JUNGLE_EDGE = 23;
	const DEEP_OCEAN = 24;
	const STONE_BEACH = 25;
	const COLD_BEACH = 26;
	const BIRCH_FOREST_HILLS = 28;
	const ROOFED_FOREST = 29;
	const COLD_TAIGA = 30;
	const COLD_TAIGA_HILLS = 31;
	const MEGA_TAIGA = 32;
	const MEGA_TAIGA_HILLS = 33;
	const EXTREME_HILLS_PLUS = 34;
	const SAVANNA = 35;
	const SAVANNA_PLATEAU = 36;
	const MESA = 37;
	const MESA_PLATEAU = 38;
	const MESA_PLATEAU_F = 39;


	const MAX_BIOMES = 256;

	/** @var Biome[] */
	private static $biomes = [];

	private $id;
	private $registered = false;
	/** @var Populator[] */
	private $populators = [];

	private $minElevation;
	private $maxElevation;

	private $groundCover = [];

	protected $rainfall = 0.5;
	protected $temperature = 0.5;
	protected $grassColor = 0;

	protected static function register($id, Biome $biome){
		self::$biomes[(int) $id] = $biome;
		$biome->setId((int) $id);
		$biome->grassColor = self::generateBiomeColor($biome->getTemperature(), $biome->getRainfall());

		$flowerPopFound = false;

		foreach($biome->getPopulators() as $populator){
			if($populator instanceof Flower){
				$flowerPopFound = true;
				break;
			}
		}

		if($flowerPopFound === false){
			$flower = new Flower();
			$biome->addPopulator($flower);
		}
	}

	public static function init(){
		self::register(self::OCEAN, new OceanBiome());
		self::register(self::PLAINS, new PlainBiome());
		self::register(self::DESERT, new DesertBiome());
		self::register(self::MOUNTAINS, new MountainsBiome());
		self::register(self::FOREST, new ForestBiome());
		self::register(self::TAIGA, new TaigaBiome());
		self::register(self::SWAMP, new SwampBiome());
		self::register(self::RIVER, new RiverBiome());

		self::register(self::ICE_PLAINS, new IcePlainsBiome());


		self::register(self::SMALL_MOUNTAINS, new SmallMountainsBiome());
		self::register(self::HELL, new HellBiome());

		self::register(self::BIRCH_FOREST, new ForestBiome(ForestBiome::TYPE_BIRCH));
		self::register(self::END, new EnderBiome());

        // Legacy PE/Bedrock biome IDs used by the experimental Realistic
        // climate map. These profiles add distinct surface/population behavior
        // while leaving the Normal generator's selection list unchanged.
        self::register(self::FROZEN_OCEAN, new RealisticBiome("Frozen Ocean", 0.0, 0.5, Block::ICE, Block::GRAVEL));
        self::register(self::FROZEN_RIVER, new RealisticBiome("Frozen River", 0.05, 0.4, Block::ICE, Block::GRAVEL));
        self::register(self::ICE_MOUNTAINS, new RealisticBiome("Ice Mountains", 0.05, 0.45, Block::SNOW_LAYER, Block::DIRT, Sapling::SPRUCE, 1, 1));
        self::register(self::MUSHROOM_ISLAND, new RealisticBiome("Mushroom Island", 0.9, 1.0, Block::MYCELIUM, Block::DIRT));
        self::register(self::MUSHROOM_SHORE, new RealisticBiome("Mushroom Shore", 0.9, 1.0, Block::GRAVEL, Block::DIRT));
        self::register(self::BEACH, new RealisticBiome("Beach", 0.8, 0.4, Block::SAND, Block::SANDSTONE));
        self::register(self::DESERT_HILLS, new RealisticBiome("Desert Hills", 1.0, 0.0, Block::SAND, Block::SANDSTONE));
        self::register(self::FOREST_HILLS, new RealisticBiome("Forest Hills", 0.7, 0.8, Block::GRASS, Block::DIRT, Sapling::OAK, 4, 3));
        self::register(self::TAIGA_HILLS, new RealisticBiome("Taiga Hills", 0.15, 0.8, Block::PODZOL, Block::DIRT, Sapling::SPRUCE, 6, 2));
        self::register(self::EXTREME_HILLS_EDGE, new RealisticBiome("Extreme Hills Edge", 0.35, 0.5, Block::GRASS, Block::DIRT, Sapling::OAK, 1, 3));
        self::register(self::JUNGLE, new RealisticBiome("Jungle", 0.95, 0.9, Block::GRASS, Block::DIRT, Sapling::OAK, 9, 7));
        self::register(self::JUNGLE_HILLS, new RealisticBiome("Jungle Hills", 0.95, 0.9, Block::GRASS, Block::DIRT, Sapling::OAK, 7, 6));
        self::register(self::JUNGLE_EDGE, new RealisticBiome("Jungle Edge", 0.9, 0.75, Block::GRASS, Block::DIRT, Sapling::OAK, 3, 4));
        self::register(self::DEEP_OCEAN, new RealisticBiome("Deep Ocean", 0.5, 0.5, Block::GRAVEL, Block::STONE));
        self::register(self::STONE_BEACH, new RealisticBiome("Stone Beach", 0.5, 0.4, Block::STONE, Block::STONE));
        self::register(self::COLD_BEACH, new RealisticBiome("Cold Beach", 0.05, 0.4, Block::GRAVEL, Block::STONE));
        self::register(self::BIRCH_FOREST_HILLS, new RealisticBiome("Birch Forest Hills", 0.5, 0.5, Block::GRASS, Block::DIRT, Sapling::BIRCH, 5, 3));
        self::register(self::ROOFED_FOREST, new RealisticBiome("Roofed Forest", 0.7, 0.8, Block::PODZOL, Block::DIRT, Sapling::OAK, 10, 2));
        self::register(self::COLD_TAIGA, new RealisticBiome("Cold Taiga", 0.0, 0.8, Block::PODZOL, Block::DIRT, Sapling::SPRUCE, 8, 1));
        self::register(self::COLD_TAIGA_HILLS, new RealisticBiome("Cold Taiga Hills", 0.0, 0.8, Block::PODZOL, Block::DIRT, Sapling::SPRUCE, 7, 1));
        self::register(self::MEGA_TAIGA, new RealisticBiome("Mega Taiga", 0.25, 0.8, Block::PODZOL, Block::DIRT, Sapling::SPRUCE, 5, 1));
        self::register(self::MEGA_TAIGA_HILLS, new RealisticBiome("Mega Taiga Hills", 0.25, 0.8, Block::PODZOL, Block::DIRT, Sapling::SPRUCE, 5, 1));
        self::register(self::EXTREME_HILLS_PLUS, new RealisticBiome("Extreme Hills+", 0.35, 0.5, Block::STONE, Block::STONE, Sapling::OAK, 1, 2));
        self::register(self::SAVANNA, new RealisticBiome("Savanna", 1.0, 0.2, Block::GRASS, Block::DIRT, Sapling::OAK, 1, 2));
        self::register(self::SAVANNA_PLATEAU, new RealisticBiome("Savanna Plateau", 1.0, 0.2, Block::GRASS, Block::DIRT, Sapling::OAK, 1, 1));
        self::register(self::MESA, new RealisticBiome("Mesa", 1.0, 0.0, Block::HARDENED_CLAY, Block::HARDENED_CLAY));
        self::register(self::MESA_PLATEAU, new RealisticBiome("Mesa Plateau", 1.0, 0.0, Block::HARDENED_CLAY, Block::HARDENED_CLAY));
        self::register(self::MESA_PLATEAU_F, new RealisticBiome("Mesa Plateau F", 1.0, 0.0, Block::HARDENED_CLAY, Block::HARDENED_CLAY));
	}

	/**
	 * @param $id
	 *
	 * @return Biome
	 */
	public static function getBiome($id){
		return isset(self::$biomes[$id]) ? self::$biomes[$id] : self::$biomes[self::OCEAN];
	}

	public function clearPopulators(){
		$this->populators = [];
	}

	public function addPopulator(Populator $populator){
		$this->populators[] = $populator;
	}

	public function populateChunk(ChunkManager $level, $chunkX, $chunkZ, Random $random, $skipSurfaceFeatures = false){
		$surfaceFeatureClasses = [
			Tree::class,
			"pocketmine\\level\\generator\\populator\\TallGrass",
			Flower::class,
			"pocketmine\\level\\generator\\populator\\Cactus",
			"pocketmine\\level\\generator\\populator\\DeadBush",
			"pocketmine\\level\\generator\\populator\\Sugarcane",
			"pocketmine\\level\\generator\\populator\\TallSugarcane",
			"pocketmine\\level\\generator\\populator\\LilyPad"
		];

		foreach($this->populators as $populator){
			if($skipSurfaceFeatures and in_array(get_class($populator), $surfaceFeatureClasses, true)){
				continue;
			}

			$treesEnabled = true;
			if($level instanceof Level){
				$treesEnabled = $level->getServer()->generateTreesEnabled;
			}elseif($level instanceof SimpleChunkManager){
				$treesEnabled = $level->isGenerationOptionEnabled("trees", true);
			}
			if(!$treesEnabled and $populator instanceof Tree){
				continue;
			}
			$populator->populate($level, $chunkX, $chunkZ, $random);
		}
	}

	public function getPopulators(){
		return $this->populators;
	}

	public function setId($id){
		if(!$this->registered){
			$this->registered = true;
			$this->id = $id;
		}
	}

	public function getId(){
		return $this->id;
	}

	public abstract function getName();

	public function getMinElevation(){
		return $this->minElevation;
	}

	public function getMaxElevation(){
		return $this->maxElevation;
	}

	public function setElevation($min, $max){
		$this->minElevation = $min;
		$this->maxElevation = $max;
	}

	/**
	 * @return Block[]
	 */
	public function getGroundCover(){
		return $this->groundCover;
	}

	/**
	 * @param Block[] $covers
	 */
	public function setGroundCover(array $covers){
		$this->groundCover = $covers;
	}

	public function getTemperature(){
		return $this->temperature;
	}

	public function getRainfall(){
		return $this->rainfall;
	}

	private static function generateBiomeColor($temperature, $rainfall){
		$x = (1 - $temperature) * 255;
		$z = (1 - $rainfall * $temperature) * 255;
		$c = self::interpolateColor(256, $x, $z, [0x47, 0xd0, 0x33], [0x6c, 0xb4, 0x93], [0xbf, 0xb6, 0x55], [0x80, 0xb4, 0x97]);
		return ((int) ($c[0] << 16)) | (int) (($c[1] << 8)) | (int) ($c[2]);
	}


	private static function interpolateColor($size, $x, $z, $c1, $c2, $c3, $c4){
		$l1 = self::lerpColor($c1, $c2, $x / $size);
		$l2 = self::lerpColor($c3, $c4, $x / $size);

		return self::lerpColor($l1, $l2, $z / $size);
	}

	private static function lerpColor($a, $b, $s){
		$invs = 1 - $s;
		return [$a[0] * $invs + $b[0] * $s, $a[1] * $invs + $b[1] * $s, $a[2] * $invs + $b[2] * $s];
	}


	/**
	 * @return int (Red|Green|Blue)
	 */
	abstract public function getColor();
}