<?php

/*
 * TerraCore full volumetric 3D terrain generator.
 * All terrain solids, air cavities, ridges, mountain masses and water channels
 * are decided from world-space 3D density fields. 2D noise is reserved for
 * climate/biome classification only; it never determines terrain height.
 */

namespace pocketmine\\level\\generator\\density3d;

use pocketmine\\block\\Block;
use pocketmine\\block\\CoalOre;
use pocketmine\\block\\DiamondOre;
use pocketmine\\block\\Dirt;
use pocketmine\\block\\GoldOre;
use pocketmine\\block\\Gravel;
use pocketmine\\block\\IronOre;
use pocketmine\\block\\LapisOre;
use pocketmine\\block\\RedstoneOre;
use pocketmine\\block\\Stone;
use pocketmine\\level\\ChunkManager;
use pocketmine\\level\\Level;
use pocketmine\\level\\generator\\biome\\Biome;
use pocketmine\\level\\generator\\Generator;
use pocketmine\\level\\generator\\noise\\Perlin;
use pocketmine\\level\\generator\\object\\OreType;
use pocketmine\\level\\generator\\populator\\GroundCover;
use pocketmine\\level\\generator\\populator\\Ore;
use pocketmine\\math\\Vector3;
use pocketmine\\utils\\Random;

class Density3D extends Generator{

    const NAME = "Density3D";
    const WATER_HEIGHT = 62;

    /** @var ChunkManager */
    private $level;
    /** @var Random */
    private $random;
    /** @var Perlin */
    private $continentNoise;
    /** @var Perlin */
    private $mountainNoise;
    /** @var Perlin */
    private $ridgeNoise;
    /** @var Perlin */
    private $detailNoise;
    /** @var Perlin */
    private $caveNoise;
    /** @var Perlin */
    private $caveDetailNoise;
    /** @var Perlin */
    private $riverNoise;
    /** @var Perlin */
    private $lakeNoise;
    /** @var Perlin */
    private $temperatureNoise;
    /** @var Perlin */
    private $rainfallNoise;
    /** @var GroundCover */
    private $groundCover;
    /** @var Ore */
    private $orePopulator;
    /** @var Ore */
    private $undergroundPopulator;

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

    private static function clamp($value, $minimum, $maximum){
        return max($minimum, min($maximum, $value));
    }

    public function init(ChunkManager $level, Random $random){
        $this->level = $level;
        $this->random = $random;
        $random->setSeed($level->getSeed());

        // Every terrain-shaping field is genuinely three-dimensional.
        // Vertical coordinate scaling creates broad geological structures
        // without flattening the field into a 2D height map.
        $this->continentNoise = new Perlin($random, 5, 0.52, 1 / 1050);
        $this->mountainNoise = new Perlin($random, 5, 0.52, 1 / 560);
        $this->ridgeNoise = new Perlin($random, 4, 0.50, 1 / 235);
        $this->detailNoise = new Perlin($random, 4, 0.50, 1 / 72);
        $this->caveNoise = new Perlin($random, 3, 0.50, 1 / 82);
        $this->caveDetailNoise = new Perlin($random, 2, 0.50, 1 / 37);
        $this->riverNoise = new Perlin($random, 3, 0.50, 1 / 265);
        $this->lakeNoise = new Perlin($random, 3, 0.50, 1 / 390);

        // Climate fields only choose biome identity and do not set terrain height.
        $this->temperatureNoise = new Perlin($random, 3, 0.50, 1 / 1900);
        $this->rainfallNoise = new Perlin($random, 3, 0.50, 1 / 1700);

        $this->groundCover = new GroundCover();
        $this->orePopulator = new Ore();
        $this->orePopulator->setOreTypes([
            new OreType(new CoalOre(), 20, 16, 0, 128),
            new OreType(new IronOre(), 20, 8, 0, 64),
            new OreType(new RedstoneOre(), 8, 7, 0, 16),
            new OreType(new LapisOre(), 1, 6, 0, 32),
            new OreType(new GoldOre(), 2, 8, 0, 32),
            new OreType(new DiamondOre(), 1, 7, 0, 16)
        ]);
        $this->undergroundPopulator = new Ore();
        $this->undergroundPopulator->setOreTypes([
            new OreType(new Dirt(), 20, 32, 0, 128),
            new OreType(new Stone(Stone::GRANITE), 20, 32, 0, 128),
            new OreType(new Stone(Stone::DIORITE), 20, 32, 0, 128),
            new OreType(new Stone(Stone::ANDESITE), 20, 32, 0, 128),
            new OreType(new Gravel(), 10, 16, 0, 128)
        ]);
    }

    /**
     * Samples the complete 3D density field in absolute world coordinates.
     * No column height, 2D relief map or 2D terrain mask is used.
     */
    private function getDensity($x, $y, $z){
        $continent = $this->continentNoise->noise3D($x, $y * 0.20, $z, true);
        $mountain = $this->mountainNoise->noise3D($x, $y * 0.34, $z, true);
        $ridge = $this->ridgeNoise->noise3D($x, $y * 0.48, $z, true);
        $detail = $this->detailNoise->noise3D($x, $y * 0.72, $z, true);

        $continentalMass = $continent * 39.0;
        $mountainMask = max(0.0, $mountain);
        $ridgeShape = pow(self::clamp(1.0 - abs($ridge), 0.0, 1.0), 2.15);
        $mountainMass = $mountainMask * $ridgeShape * 76.0;
        $fineRelief = $detail * 8.5;

        // The vertical bias intersects the 3D geological fields to create
        // oceans, continental shelves, broad plateaus, tall ranges and valleys.
        $density = self::WATER_HEIGHT - $y
            + $continentalMass
            + $mountainMass
            + $fineRelief;

        // Rivers and lakes are volumetric erosional voids, not 2D height edits.
        if($y >= 43 and $y <= 68){
            $river = abs($this->riverNoise->noise3D($x, $y * 0.30, $z, true));
            if($river < 0.035){
                $density -= 42.0 * (1.0 - $river / 0.035);
            }
            $lake = abs($this->lakeNoise->noise3D($x, $y * 0.24, $z, true));
            if($lake < 0.018){
                $density -= 35.0 * (1.0 - $lake / 0.018);
            }
        }

        return $density;
    }

    /**
     * Climate-only biome selection. Terrain geometry is sampled independently
     * from 3D density and is never derived from these 2D climate values.
     */
    private function getBiomeAt($worldX, $worldZ){
        $temperature = self::clamp(
            0.50 + $this->temperatureNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );
        $rainfall = self::clamp(
            0.50 + $this->rainfallNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );
        $continent = $this->continentNoise->noise3D($worldX, self::WATER_HEIGHT * 0.20, $worldZ, true);
        $mountain = $this->mountainNoise->noise3D($worldX, self::WATER_HEIGHT * 0.34, $worldZ, true);

        if($continent < -0.34){
            $biomeId = $temperature < 0.22 ? Biome::FROZEN_OCEAN : Biome::OCEAN;
        }elseif($temperature > 0.78 and $rainfall < 0.24){
            $biomeId = Biome::MESA;
        }elseif($temperature > 0.76 and $rainfall < 0.42){
            $biomeId = Biome::SAVANNA;
        }elseif($temperature > 0.72 and $rainfall > 0.72){
            $biomeId = Biome::JUNGLE;
        }elseif($temperature < 0.22){
            $biomeId = $mountain > 0.18 ? Biome::ICE_MOUNTAINS : Biome::ICE_PLAINS;
        }elseif($mountain > 0.22){
            $biomeId = Biome::MOUNTAINS;
        }elseif($temperature < 0.38 and $rainfall > 0.48){
            $biomeId = Biome::TAIGA;
        }elseif($rainfall > 0.68){
            $biomeId = Biome::FOREST;
        }else{
            $biomeId = Biome::PLAINS;
        }

        return Biome::getBiome($biomeId);
    }

    public function generateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x3d71a9b5 ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;
        $generateCaves = ($this->level instanceof Level) && $this->level->getServer()->generateCavesEnabled;

        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $biome = $this->getBiomeAt($worldX, $worldZ);
                $chunk->setBiomeId($x, $z, $biome->getId());
                $color = $biome->getColor();
                $chunk->setBiomeColor($x, $z, ($color >> 16) & 0xff, ($color >> 8) & 0xff, $color & 0xff);
                $chunk->setBlockId($x, 0, $z, Block::BEDROCK);

                for($y = 1; $y <= 127; ++$y){
                    $density = $this->getDensity($worldX, $y, $worldZ);
                    $solid = $density > 0.0;

                    if($solid and $generateCaves and $y > 7 and $y < 121){
                        $cave = abs($this->caveNoise->noise3D($worldX, $y * 0.42, $worldZ, true));
                        $caveDetail = abs($this->caveDetailNoise->noise3D($worldX, $y * 0.68, $worldZ, true));
                        if($cave < 0.105 and $caveDetail < 0.34){
                            $solid = false;
                        }
                    }

                    if($solid){
                        $chunk->setBlockId($x, $y, $z, Block::STONE);
                    }elseif($y <= self::WATER_HEIGHT){
                        $chunk->setBlockId($x, $y, $z, Block::STILL_WATER);
                    }
                }
            }
        }

        $this->groundCover->populate($this->level, $chunkX, $chunkZ, $this->random);
    }

    public function populateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x3d71a9b5 ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
        $this->undergroundPopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        if(!($this->level instanceof Level) or $this->level->getServer()->generateOresEnabled){
            $this->orePopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        }
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $biome = Biome::getBiome($chunk->getBiomeId(7, 7));
        $biome->populateChunk($this->level, $chunkX, $chunkZ, $this->random);
    }

    public function getSpawn(){
        $x = 127;
        $z = 127;
        for($y = 126; $y > 1; --$y){
            if($this->getDensity($x, $y, $z) > 0.0){
                return new Vector3(127.5, min(125, $y + 3), 127.5);
            }
        }
        return new Vector3(127.5, self::WATER_HEIGHT + 2, 127.5);
    }
}
