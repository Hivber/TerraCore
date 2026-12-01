<?php

/*
 * TerraCore realistic terrain generator.
 *
 * This generator is an independent implementation inspired by the multi-noise,
 * biome-aware density-field approach used by later Bedrock world generation.
 * It intentionally uses only the block and biome APIs available in this
 * Genisys codebase.
 */

namespace pocketmine\level\generator\realistic;

use pocketmine\block\Block;
use pocketmine\block\CoalOre;
use pocketmine\block\DiamondOre;
use pocketmine\block\Dirt;
use pocketmine\block\GoldOre;
use pocketmine\block\Gravel;
use pocketmine\block\IronOre;
use pocketmine\block\LapisOre;
use pocketmine\block\RedstoneOre;
use pocketmine\block\Stone;
use pocketmine\level\ChunkManager;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\biome\BiomeSelector;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\noise\Perlin;
use pocketmine\level\generator\object\OreType;
use pocketmine\level\generator\populator\GroundCover;
use pocketmine\level\generator\populator\Lake;
use pocketmine\level\generator\populator\Ore;
use pocketmine\level\generator\populator\Populator;
use pocketmine\level\Level;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;

class Realistic extends Generator{

	const NAME = "Realistic";
	const WATER_HEIGHT = 62;
	const XZ_SAMPLE = 4;
	const Y_SAMPLE = 8;

	/** @var ChunkManager */
	private $level;
	/** @var Random */
	private $random;

	/** @var Perlin */
	private $minLimitNoise;
	/** @var Perlin */
	private $maxLimitNoise;
	/** @var Perlin */
	private $mainNoise;
	/** @var Perlin */
	private $surfaceNoise;
	/** @var Perlin */
	private $scaleNoise;
	/** @var Perlin */
	private $depthNoise;
	/** @var Perlin */
	private $forestNoise;
	/** @var Perlin */
	private $riverNoise;
	/** @var Perlin */
	private $continentNoise;
	/** @var Perlin */
	private $warpXNoise;
	/** @var Perlin */
	private $warpZNoise;
	/** @var Perlin */
	private $ridgeNoise;
	/** @var Perlin */
	private $mountainDetailNoise;
	/** @var Perlin */
	private $erosionNoise;
	/** @var Perlin */
	private $valleyNoise;
	/** @var Perlin */
	private $caveNoise;
	/** @var Perlin */
	private $caveDetailNoise;
	/** @var BiomeSelector */
	private $selector;
	/** @var Biome[] Cache scoped to the chunk currently being generated */
	private $biomePickCache = [];

	/** @var Populator[] */
	private $generationPopulators = [];
	/** @var Populator[] */
	private $populators = [];

	public function __construct(array $options = []){
	}

	public function getName(){
		return self::NAME;
	}

	public function getSettings(){
		return [];
	}

	public function getWaterHeight() : int{
		return self::WATER_HEIGHT;
	}

	public function init(ChunkManager $level, Random $random){
		$this->level = $level;
		$this->random = $random;
		$seed = $level->getSeed();

		$random->setSeed($seed);
		$this->minLimitNoise = new Perlin($random, 16, 0.5, 1 / 256);
		$this->maxLimitNoise = new Perlin($random, 16, 0.5, 1 / 256);
		$this->mainNoise = new Perlin($random, 8, 0.5, 1 / 128);
		$this->surfaceNoise = new Perlin($random, 4, 0.5, 1 / 48);
		$this->scaleNoise = new Perlin($random, 10, 0.5, 1 / 256);
		$this->depthNoise = new Perlin($random, 16, 0.5, 1 / 256);
		$this->forestNoise = new Perlin($random, 8, 0.5, 1 / 192);
		$this->riverNoise = new Perlin($random, 2, 0.5, 1 / 128);
		$this->continentNoise = new Perlin($random, 3, 0.5, 1 / 1150);
		$this->warpXNoise = new Perlin($random, 2, 0.5, 1 / 520);
		$this->warpZNoise = new Perlin($random, 2, 0.5, 1 / 520);
		$this->ridgeNoise = new Perlin($random, 4, 0.5, 1 / 210);
		$this->mountainDetailNoise = new Perlin($random, 3, 0.5, 1 / 72);
		$this->erosionNoise = new Perlin($random, 3, 0.5, 1 / 330);
		$this->valleyNoise = new Perlin($random, 2, 0.5, 1 / 260);
		$this->caveNoise = new Perlin($random, 1, 0.5, 1 / 48);
		$this->caveDetailNoise = new Perlin($random, 1, 0.5, 1 / 64);

		$random->setSeed($seed);
		$this->selector = new BiomeSelector($random, function($temperature, $rainfall){
			if($rainfall < 0.25){
				if($temperature < 0.7){
					return Biome::OCEAN;
				}elseif($temperature < 0.85){
					return Biome::RIVER;
				}
				return Biome::SWAMP;
			}elseif($rainfall < 0.60){
				if($temperature < 0.25){
					return Biome::ICE_PLAINS;
				}elseif($temperature < 0.75){
					return Biome::PLAINS;
				}
				return Biome::DESERT;
			}elseif($rainfall < 0.80){
				if($temperature < 0.25){
					return Biome::TAIGA;
				}elseif($temperature < 0.75){
					return Biome::FOREST;
				}
				return Biome::BIRCH_FOREST;
			}else{
				if($temperature < 0.25){
					return Biome::MOUNTAINS;
				}elseif($temperature < 0.70){
					return Biome::SMALL_MOUNTAINS;
				}
				return Biome::FOREST;
			}
		}, Biome::getBiome(Biome::OCEAN));

		$biomeIds = [
			Biome::OCEAN, Biome::PLAINS, Biome::DESERT, Biome::MOUNTAINS,
			Biome::FOREST, Biome::TAIGA, Biome::SWAMP, Biome::RIVER,
			Biome::ICE_PLAINS, Biome::SMALL_MOUNTAINS, Biome::BIRCH_FOREST
		];
		foreach($biomeIds as $biomeId){
			$this->selector->addBiome(Biome::getBiome($biomeId));
		}
		$this->selector->recalculate();

		$this->generationPopulators[] = new GroundCover();
		$this->generationPopulators[] = new Lake();

		$ores = new Ore();
		$ores->setOreTypes([
			new OreType(new CoalOre(), 20, 16, 0, 128),
			new OreType(new IronOre(), 20, 8, 0, 64),
			new OreType(new RedstoneOre(), 8, 7, 0, 16),
			new OreType(new LapisOre(), 1, 6, 0, 32),
			new OreType(new GoldOre(), 2, 8, 0, 32),
			new OreType(new DiamondOre(), 1, 7, 0, 16),
			new OreType(new Dirt(), 20, 32, 0, 128),
			new OreType(new Stone(Stone::GRANITE), 20, 32, 0, 128),
			new OreType(new Stone(Stone::DIORITE), 20, 32, 0, 128),
			new OreType(new Stone(Stone::ANDESITE), 20, 32, 0, 128),
			new OreType(new Gravel(), 10, 16, 0, 128)
		]);
		$this->populators[] = $ores;
	}

	private function pickBiome($x, $z){
		$index = Level::chunkHash($x, $z);
		if(isset($this->biomePickCache[$index])){
			return $this->biomePickCache[$index];
		}
		$hash = $x * 2345803 ^ $z * 9236449 ^ $this->level->getSeed();
		$hash *= $hash + 223;
		$xNoise = $hash >> 20 & 3;
		$zNoise = $hash >> 22 & 3;
		if($xNoise === 3){
			$xNoise = 1;
		}
		if($zNoise === 3){
			$zNoise = 1;
		}
		return $this->biomePickCache[$index] = $this->selector->pickBiome($x + $xNoise - 1, $z + $zNoise - 1);
	}

	private function getBiomeShape($biomeId){
		switch($biomeId){
			case Biome::OCEAN:
				return [-0.62, 0.10];
			case Biome::RIVER:
				return [-0.28, 0.06];
			case Biome::MOUNTAINS:
				return [0.88, 0.58];
			case Biome::SMALL_MOUNTAINS:
				return [0.48, 0.36];
			case Biome::FOREST:
			case Biome::BIRCH_FOREST:
				return [0.16, 0.22];
			case Biome::TAIGA:
				return [0.20, 0.25];
			case Biome::SWAMP:
				return [-0.08, 0.08];
			case Biome::DESERT:
			case Biome::ICE_PLAINS:
			case Biome::PLAINS:
			default:
				return [0.12, 0.09];
		}
	}

	/**
	 * Returns smoothed biome parameters and a natural river-channel mask.
	 */
	private function getColumnInfo($x, $z){
		$centerBiome = $this->pickBiome($x, $z);
		$depth = 0.0;
		$scale = 0.0;
		$weightSum = 0.0;
		$color = [0.0, 0.0, 0.0];

		for($sx = -2; $sx <= 2; ++$sx){
			for($sz = -2; $sz <= 2; ++$sz){
				$biome = ($sx === 0 and $sz === 0) ? $centerBiome : $this->pickBiome($x + $sx, $z + $sz);
				$shape = $this->getBiomeShape($biome->getId());
				$weight = exp(-(($sx * $sx) + ($sz * $sz)) / 8);
				$depth += $shape[0] * $weight;
				$scale += $shape[1] * $weight;
				$packed = $biome->getColor();
				$color[0] += (($packed >> 16) & 0xff) * (($packed >> 16) & 0xff) * $weight;
				$color[1] += (($packed >> 8) & 0xff) * (($packed >> 8) & 0xff) * $weight;
				$color[2] += ($packed & 0xff) * ($packed & 0xff) * $weight;
				$weightSum += $weight;
			}
		}

		$depth /= $weightSum;
		$scale /= $weightSum;
		$warpX = $this->warpXNoise->noise2D($x, $z, true) * 72.0;
		$warpZ = $this->warpZNoise->noise2D($x, $z, true) * 72.0;
		$warpedX = $x + $warpX;
		$warpedZ = $z + $warpZ;
		$continent = $this->continentNoise->noise2D($warpedX, $warpedZ, true);
		$ridgeBase = abs($this->ridgeNoise->noise2D($warpedX, $warpedZ, true));
		$ridgeDetail = abs($this->mountainDetailNoise->noise2D($x, $z, true));
		$ridge = pow(max(0.0, 1.0 - $ridgeBase), 2.0) * (0.72 + 0.28 * (1.0 - $ridgeDetail));
		$erosion = $this->erosionNoise->noise2D($x, $z, true);
		$valley = abs($this->valleyNoise->noise2D($warpedX, $warpedZ, true));
		$riverValue = abs($this->riverNoise->noise2D($warpedX, $warpedZ, true));
		$riverStrength = max(0.0, min(1.0, (0.055 - $riverValue) / 0.042));
		$depthNoise = $this->depthNoise->noise2D($x, $z, true);
		$surfaceNoise = $this->surfaceNoise->noise2D($x, $z, true);
		$scaleNoise = $this->scaleNoise->noise2D($x, $z, true);
		$forestNoise = $this->forestNoise->noise2D($x, $z, true);

		$biomeId = $centerBiome->getId();
		if($riverStrength > 0.55){
			$biomeId = Biome::RIVER;
			$depth = $depth * (1 - $riverStrength) - 0.28 * $riverStrength;
			$scale = $scale * (1 - $riverStrength) + 0.06 * $riverStrength;
		}

		$colorResult = [
			sqrt($color[0] / $weightSum),
			sqrt($color[1] / $weightSum),
			sqrt($color[2] / $weightSum)
		];
		if($riverStrength > 0.55){
			$riverColor = Biome::getBiome(Biome::RIVER)->getColor();
			$colorResult = [($riverColor >> 16) & 0xff, ($riverColor >> 8) & 0xff, $riverColor & 0xff];
		}

		return [
			"biome" => $biomeId,
			"depth" => $depth,
			"scale" => $scale,
			"river" => $riverStrength,
			"depthNoise" => $depthNoise,
			"surfaceNoise" => $surfaceNoise,
			"scaleNoise" => $scaleNoise,
			"forestNoise" => $forestNoise,
			"continent" => $continent,
			"ridge" => $ridge,
			"erosion" => $erosion,
			"valley" => $valley,
			"color" => $colorResult
		];
	}

	private function sampleDensity($worldX, $worldY, $worldZ, array $column){
		$minimum = $this->minLimitNoise->noise3D($worldX, $worldY, $worldZ, true);
		$maximum = $this->maxLimitNoise->noise3D($worldX, $worldY, $worldZ, true);
		$main = ($this->mainNoise->noise3D($worldX, $worldY, $worldZ, true) + 1) / 2;
		$main = max(0.0, min(1.0, $main));
		$limit = $minimum + ($maximum - $minimum) * $main;

		$amplitude = 1.0 + max(0.0, $column["scale"] + $column["scaleNoise"] * 0.10) * 2.5;
		$landMask = max(0.0, min(1.0, ($column["continent"] + 0.18) * 1.35));
		$mountainMask = max(0.0, min(1.0, $landMask * (0.55 + max(0.0, $column["depth"]))));
		$continentalRelief = $column["continent"] * 1.55;
		$mountainRelief = $column["ridge"] * $mountainMask * 4.1;
		$detailRelief = $column["surfaceNoise"] * 0.55 + $column["scaleNoise"] * 0.35;
		$erosionRelief = $column["erosion"] * (0.45 + (1.0 - $landMask) * 0.25);
		$valleyCut = max(0.0, 0.075 - $column["valley"]) * 5.0 * $landMask;
		$heightBias = $column["depth"] * 1.45 + $column["depthNoise"] * 0.85 + $column["forestNoise"] * 0.18 + $continentalRelief + $mountainRelief + $detailRelief + $erosionRelief - $valleyCut;
		$verticalGradient = (64 - $worldY) / 10.0;

		return $verticalGradient + $heightBias + $limit * $amplitude - $column["river"] * 2.0;
	}

	private static function lerp($a, $b, $t){
		return $a + ($b - $a) * $t;
	}

	private function interpolateDensity(array &$grid, $x, $y, $z){
		$gx = intdiv($x, self::XZ_SAMPLE);
		$gz = intdiv($z, self::XZ_SAMPLE);
		$gy = intdiv($y, self::Y_SAMPLE);
		$fx = ($x % self::XZ_SAMPLE) / self::XZ_SAMPLE;
		$fz = ($z % self::XZ_SAMPLE) / self::XZ_SAMPLE;
		$fy = ($y % self::Y_SAMPLE) / self::Y_SAMPLE;

		$a0 = self::lerp($grid[$gx][$gz][$gy], $grid[$gx + 1][$gz][$gy], $fx);
		$a1 = self::lerp($grid[$gx][$gz + 1][$gy], $grid[$gx + 1][$gz + 1][$gy], $fx);
		$b0 = self::lerp($grid[$gx][$gz][$gy + 1], $grid[$gx + 1][$gz][$gy + 1], $fx);
		$b1 = self::lerp($grid[$gx][$gz + 1][$gy + 1], $grid[$gx + 1][$gz + 1][$gy + 1], $fx);

		return self::lerp(self::lerp($a0, $a1, $fz), self::lerp($b0, $b1, $fz), $fy);
	}

	public function generateChunk($chunkX, $chunkZ){
		$this->random->setSeed(0xdeadbeef ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
		$this->biomePickCache = [];
		$chunk = $this->level->getChunk($chunkX, $chunkZ);
		$worldBaseX = $chunkX << 4;
		$worldBaseZ = $chunkZ << 4;
		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				$info = $this->getColumnInfo($worldBaseX + $x, $worldBaseZ + $z);
				$chunk->setBiomeId($x, $z, $info["biome"]);
				$chunk->setBiomeColor($x, $z, $info["color"][0], $info["color"][1], $info["color"][2]);
			}
		}

		$grid = [];
		for($gx = 0; $gx <= 16; $gx += self::XZ_SAMPLE){
			$grid[$gx] = [];
			for($gz = 0; $gz <= 16; $gz += self::XZ_SAMPLE){
				$grid[$gx][$gz] = [];
				$worldX = $worldBaseX + $gx;
				$worldZ = $worldBaseZ + $gz;
				$column = $this->getColumnInfo($worldX, $worldZ);
				for($gy = 0; $gy <= 128; $gy += self::Y_SAMPLE){
					$grid[$gx][$gz][$gy / self::Y_SAMPLE] = $this->sampleDensity($worldX, $gy, $worldZ, $column);
				}
			}
		}

		for($x = 0; $x < 16; ++$x){
			for($z = 0; $z < 16; ++$z){
				for($y = 127; $y >= 0; --$y){
					if($y === 0){
						$chunk->setBlockId($x, $y, $z, Block::BEDROCK);
						continue;
					}

					$density = $this->interpolateDensity($grid, $x, $y, $z);
					if($density > 0){
						$blockId = Block::STONE;

						if($y > 4 and $y < 58){
							$worldX = $worldBaseX + $x;
							$worldZ = $worldBaseZ + $z;
							$cave = abs($this->caveNoise->noise3D($worldX, $y, $worldZ, true));
							$caveDetail = $this->caveDetailNoise->noise3D($worldX, $y, $worldZ, true);
							if($cave < 0.055 and $caveDetail > -0.30){
								$blockId = Block::AIR;
							}
						}

						$chunk->setBlockId($x, $y, $z, $blockId);
					}elseif($y <= self::WATER_HEIGHT){
						$chunk->setBlockId($x, $y, $z, Block::STILL_WATER);
					}
				}
			}
		}

		foreach($this->generationPopulators as $populator){
			$populator->populate($this->level, $chunkX, $chunkZ, $this->random);
		}
	}

	public function populateChunk($chunkX, $chunkZ){
		$this->random->setSeed(0xdeadbeef ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());

		foreach($this->populators as $populator){
			$populator->populate($this->level, $chunkX, $chunkZ, $this->random);
		}

		$chunk = $this->level->getChunk($chunkX, $chunkZ);
		$biome = Biome::getBiome($chunk->getBiomeId(7, 7));
		$biome->populateChunk($this->level, $chunkX, $chunkZ, $this->random);
	}

	public function getSpawn(){
		return new Vector3(127.5, 80, 127.5);
	}
}
