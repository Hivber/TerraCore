<?php

/*
 * TerraCore experimental 3D density terrain generator.
 * Inspired by the volumetric sampling approach used by PocketMine-MP.
 * This implementation is written for TerraCore's PHP 7.2 / PE 0.14 runtime.
 */

namespace pocketmine\level\generator\density3d;

use pocketmine\block\Block;
use pocketmine\level\ChunkManager;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\noise\Perlin;
use pocketmine\level\generator\populator\GroundCover;
use pocketmine\level\generator\populator\Ore;
use pocketmine\level\generator\object\OreType;
use pocketmine\block\CoalOre;
use pocketmine\block\DiamondOre;
use pocketmine\block\GoldOre;
use pocketmine\block\IronOre;
use pocketmine\block\LapisOre;
use pocketmine\block\RedstoneOre;
use pocketmine\block\Dirt;
use pocketmine\block\Gravel;
use pocketmine\block\Stone;
use pocketmine\level\Level;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;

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
    private $plainNoise;
    /** @var Perlin */
    private $erosionNoise;
    /** @var Perlin */
    private $temperatureNoise;
    /** @var Perlin */
    private $rainfallNoise;
    /** @var Perlin */
    private $volumeNoise;
    /** @var Perlin */
    private $detailNoise;
    /** @var Perlin */
    private $caveNoise;
    /** @var Perlin */
    private $caveDetailNoise;
    /** @var Perlin */
    private $riverNoise;
    /** @var Perlin */
    private $riverWarpNoise;
    /** @var Perlin */
    private $lakeNoise;
    /** @var Perlin */
    private $lakeRegionNoise;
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

    private static function smoothStep($edge0, $edge1, $value){
        $t = self::clamp(($value - $edge0) / ($edge1 - $edge0), 0.0, 1.0);
        return $t * $t * (3.0 - 2.0 * $t);
    }

    public function init(ChunkManager $level, Random $random){
        $this->level = $level;
        $this->random = $random;
        $seed = $level->getSeed();

        $random->setSeed($seed);
        $this->continentNoise = new Perlin($random, 3, 0.52, 1 / 1500);
        $this->mountainNoise = new Perlin($random, 3, 0.52, 1 / 720);
        $this->ridgeNoise = new Perlin($random, 4, 0.52, 1 / 245);
        $this->plainNoise = new Perlin($random, 4, 0.50, 1 / 190);
        $this->erosionNoise = new Perlin($random, 3, 0.50, 1 / 360);
        $this->temperatureNoise = new Perlin($random, 2, 0.50, 1 / 1900);
        $this->rainfallNoise = new Perlin($random, 2, 0.50, 1 / 1700);
        $this->riverNoise = new Perlin($random, 2, 0.50, 1 / 310);
        $this->riverWarpNoise = new Perlin($random, 2, 0.50, 1 / 880);
        $this->lakeNoise = new Perlin($random, 2, 0.50, 1 / 430);
        $this->lakeRegionNoise = new Perlin($random, 2, 0.50, 1 / 690);

        // Volumetric fields are sampled on a coarse 3D lattice and interpolated
        // by Generator::getFastNoise3D(), following PocketMine's memory model.
        $this->volumeNoise = new Perlin($random, 3, 0.50, 1 / 92);
        $this->detailNoise = new Perlin($random, 2, 0.50, 1 / 34);
        $this->caveNoise = new Perlin($random, 2, 0.50, 1 / 58);
        $this->caveDetailNoise = new Perlin($random, 1, 0.50, 1 / 31);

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
     * 2D macro fields define continents, relief, climate and drainage.
     * The final solid/air decision is made by the 3D density field below.
     */
    private function getSurfaceControl($worldX, $worldZ){
        $continent = $this->continentNoise->noise2D($worldX, $worldZ, true);
        $land = self::smoothStep(-0.075, 0.105, $continent);
        $height = 43.0 + 17.0 * $land + max(0.0, $continent) * 72.0;

        $mountain = self::smoothStep(-0.02, 0.12,
            $this->mountainNoise->noise2D($worldX, $worldZ, true));
        $ridge = abs($this->ridgeNoise->noise2D($worldX, $worldZ, true));
        $ridgeShape = pow(self::clamp(1.0 - $ridge * 2.6, 0.0, 1.0), 1.45);
        $height += $mountain * (10.0 + 40.0 * $ridgeShape);
        $height += $this->plainNoise->noise2D($worldX, $worldZ, true) * (5.0 + 7.0 * $land);
        $height += $this->erosionNoise->noise2D($worldX, $worldZ, true) * (4.0 + 5.0 * $mountain);

        $warpX = $this->riverWarpNoise->noise2D($worldX, $worldZ, true) * 92.0;
        $warpZ = $this->riverWarpNoise->noise2D($worldX + 731.0, $worldZ - 419.0, true) * 92.0;
        $riverValue = abs($this->riverNoise->noise2D($worldX + $warpX, $worldZ + $warpZ, true));
        $river = (1.0 - self::smoothStep(0.012, 0.052, $riverValue)) * $land;

        $lakeValue = abs($this->lakeNoise->noise2D($worldX, $worldZ, true));
        $lakeRegion = self::smoothStep(-0.18, 0.24,
            $this->lakeRegionNoise->noise2D($worldX, $worldZ, true));
        $lake = (1.0 - self::smoothStep(0.025, 0.085, $lakeValue)) * $lakeRegion * $land;
        if($height > 66.0 and $height < 94.0 and $mountain < 0.62){
            $height = $height * (1.0 - $lake) + 58.0 * $lake;
        }else{
            $lake = 0.0;
        }
        if($river > 0.0){
            $height = $height * (1.0 - $river) + 54.0 * $river;
        }

        $height = self::clamp($height, 6.0, 108.0);
        $temperature = self::clamp(
            0.50 + $this->temperatureNoise->noise2D($worldX, $worldZ, true) * 0.32
            + (64.0 - $height) / 300.0, 0.0, 1.0
        );
        $rainfall = self::clamp(
            0.50 + $this->rainfallNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );

        if($height < self::WATER_HEIGHT - 3){
            $biomeId = $temperature < 0.22 ? Biome::FROZEN_OCEAN : ($height < 39.0 ? Biome::DEEP_OCEAN : Biome::OCEAN);
        }elseif($river > 0.72){
            $biomeId = $temperature < 0.22 ? Biome::FROZEN_RIVER : Biome::RIVER;
        }elseif($temperature > 0.78 and $rainfall < 0.24){
            $biomeId = Biome::MESA;
        }elseif($temperature > 0.76 and $rainfall < 0.42){
            $biomeId = Biome::SAVANNA;
        }elseif($temperature > 0.72 and $rainfall > 0.72){
            $biomeId = Biome::JUNGLE;
        }elseif($temperature < 0.22){
            $biomeId = $mountain > 0.55 ? Biome::ICE_MOUNTAINS : Biome::ICE_PLAINS;
        }elseif($mountain > 0.62){
            $biomeId = Biome::MOUNTAINS;
        }elseif($temperature < 0.38 and $rainfall > 0.48){
            $biomeId = Biome::TAIGA;
        }elseif($rainfall > 0.68){
            $biomeId = Biome::FOREST;
        }else{
            $biomeId = Biome::PLAINS;
        }

        return [
            "height" => $height,
            "biome" => Biome::getBiome($biomeId),
            "land" => $land,
            "mountain" => $mountain,
            "river" => $river,
            "lake" => $lake
        ];
    }

    public function generateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x3d71a9b5 ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;

        // A 2x4x2 lattice gives the mountain surface more horizontal detail
        // while retaining bounded memory and deterministic shared chunk edges.
        $volume = Generator::getFastNoise3D(
            $this->volumeNoise, 16, 128, 16, 2, 4, 2, $baseX, 0, $baseZ
        );
        $detail = Generator::getFastNoise3D(
            $this->detailNoise, 16, 128, 16, 2, 4, 2, $baseX, 0, $baseZ
        );
        $generateCaves = ($this->level instanceof Level) && $this->level->getServer()->generateCavesEnabled;
        $caves = null;
        $caveDetail = null;
        if($generateCaves){
            $caves = Generator::getFastNoise3D(
                $this->caveNoise, 16, 128, 16, 2, 4, 2, $baseX, 0, $baseZ
            );
            $caveDetail = Generator::getFastNoise3D(
                $this->caveDetailNoise, 16, 128, 16, 2, 4, 2, $baseX, 0, $baseZ
            );
        }

        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $control = $this->getSurfaceControl($worldX, $worldZ);
                $biome = $control["biome"];
                $chunk->setBiomeId($x, $z, $biome->getId());
                $color = $biome->getColor();
                $chunk->setBiomeColor($x, $z, ($color >> 16) & 0xff, ($color >> 8) & 0xff, $color & 0xff);
                $chunk->setBlockId($x, 0, $z, Block::BEDROCK);

                for($y = 1; $y <= 127; ++$y){
                    // Positive density means solid terrain. The vertical
                    // gradient anchors the volume to the 2D macro landform;
                    // 3D noise perturbs the whole rock mass, not just its top.
                    $mountainStrength = $control["mountain"];
                    $volumeAmplitude = 4.0 + $control["land"] * 2.0 + $mountainStrength * 10.0;
                    $detailAmplitude = 1.2 + $mountainStrength * 3.2;
                    $density = $control["height"] - $y
                        + $volume[$x][$z][$y] * $volumeAmplitude
                        + $detail[$x][$z][$y] * $detailAmplitude;

                    $solid = $density > 0.0;
                    if($solid and $generateCaves and $y > 7
                        and $y < $control["height"] - 6
                        and abs($caves[$x][$z][$y]) < 0.075
                        and abs($caveDetail[$x][$z][$y]) < 0.20){
                        $solid = false;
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
        // Underground stone variants and filler remain independent from the
        // ore-generation toggle, matching the legacy Normal generator.
        $this->undergroundPopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        if(!($this->level instanceof Level) or $this->level->getServer()->generateOresEnabled){
            $this->orePopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        }
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $biome = Biome::getBiome($chunk->getBiomeId(7, 7));
        $biome->populateChunk($this->level, $chunkX, $chunkZ, $this->random);
    }

    public function getSpawn(){
        if($this->continentNoise === null){
            return new Vector3(127.5, self::WATER_HEIGHT + 2, 127.5);
        }
        $control = $this->getSurfaceControl(127, 127);
        $spawnY = max(self::WATER_HEIGHT + 2, min(124, $control["height"] + 4));
        return new Vector3(127.5, $spawnY, 127.5);
    }
}
