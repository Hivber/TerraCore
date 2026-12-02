<?php

/*
 * TerraCore Realistic terrain generator.
 *
 * Rewritten as a continuous 2D height-map generator. Each world column is
 * calculated directly from absolute world coordinates; no chunk-local
 * density grid or interpolated array indices are used.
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
use pocketmine\level\generator\populator\Ore;
use pocketmine\level\generator\populator\Populator;
use pocketmine\level\Level;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;

class Realistic extends Generator{

    const NAME = "Realistic";
    const WATER_HEIGHT = 62;
    const WORLD_MIN_Y = 1;
    const WORLD_MAX_Y = 127;

    /** @var ChunkManager */
    private $level;
    /** @var Random */
    private $random;

    /** @var Perlin */
    private $continentNoise;
    /** @var Perlin */
    private $warpXNoise;
    /** @var Perlin */
    private $warpZNoise;
    /** @var Perlin */
    private $mountainRegionNoise;
    /** @var Perlin */
    private $mountainChainNoise;
    /** @var Perlin */
    private $mountainChainWarpNoise;
    /** @var Perlin */
    private $ridgeNoise;
    /** @var Perlin */
    private $mountainDetailNoise;
    /** @var Perlin */
    private $plainNoise;
    /** @var Perlin */
    private $erosionNoise;
    /** @var Perlin */
    private $riverNoise;
    /** @var Perlin */
    private $riverWarpNoise;
    /** @var Perlin */
    private $lakeNoise;
    /** @var Perlin */
    private $lakeRegionNoise;
    /** @var Perlin */
    private $temperatureNoise;
    /** @var Perlin */
    private $rainfallNoise;
    /** @var Perlin */
    private $caveNoise;

    /** @var BiomeSelector */
    private $selector;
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

    private static function clamp($value, $minimum, $maximum){
        return max($minimum, min($maximum, $value));
    }

    private static function smoothStep($edge0, $edge1, $value){
        $t = self::clamp(($value - $edge0) / ($edge1 - $edge0), 0.0, 1.0);
        return $t * $t * (3.0 - 2.0 * $t);
    }

    /**
     * Selects a classic PE biome from independent climate, relief and
     * geographic fields. All IDs are registered by Biome::init().
     */
    private function getClimateBiome($temperature, $rainfall, $mountainRegion, $height, $worldX, $worldZ){
        $detail = $this->plainNoise->noise2D($worldX * 0.55, $worldZ * 0.55, true);
        $wetland = $this->lakeRegionNoise->noise2D($worldX, $worldZ, true);

        if($temperature > 0.78 and $rainfall < 0.24){
            return Biome::getBiome($detail > 0.25 ? Biome::MESA_PLATEAU : Biome::MESA);
        }
        if($temperature > 0.76 and $rainfall < 0.42){
            return Biome::getBiome($detail > 0.38 ? Biome::SAVANNA_PLATEAU : Biome::SAVANNA);
        }
        if($temperature > 0.72 and $rainfall > 0.72){
            if($wetland > 0.78){
                return Biome::getBiome(Biome::SWAMP);
            }
            return Biome::getBiome($detail > 0.35 ? Biome::JUNGLE_HILLS : ($detail < -0.35 ? Biome::JUNGLE_EDGE : Biome::JUNGLE));
        }
        if($temperature < 0.22){
            if($mountainRegion > 0.58){
                return Biome::getBiome(Biome::ICE_MOUNTAINS);
            }
            return Biome::getBiome($detail > 0.25 ? Biome::COLD_TAIGA : Biome::ICE_PLAINS);
        }
        if($mountainRegion > 0.68){
            return Biome::getBiome($temperature < 0.42 ? Biome::EXTREME_HILLS_PLUS : Biome::MOUNTAINS);
        }elseif($mountainRegion > 0.52){
            return Biome::getBiome($detail > 0.25 ? Biome::FOREST_HILLS : Biome::SMALL_MOUNTAINS);
        }
        if($temperature < 0.38 and $rainfall > 0.48){
            return Biome::getBiome($detail > 0.28 ? Biome::MEGA_TAIGA : Biome::TAIGA);
        }
        if($temperature > 0.38 and $temperature < 0.65 and $rainfall > 0.68){
            return Biome::getBiome($detail > 0.38 ? Biome::ROOFED_FOREST : Biome::FOREST);
        }
        if($temperature > 0.42 and $temperature < 0.68 and $rainfall > 0.42){
            return Biome::getBiome($detail > 0.48 ? Biome::BIRCH_FOREST_HILLS : Biome::BIRCH_FOREST);
        }
        if($height > 72 and $mountainRegion > 0.30){
            return Biome::getBiome(Biome::EXTREME_HILLS_EDGE);
        }
        if($rainfall < 0.30){
            return Biome::getBiome($temperature > 0.68 ? Biome::DESERT_HILLS : Biome::PLAINS);
        }
        if($wetland > 0.84 and $rainfall > 0.60){
            return Biome::getBiome(Biome::MUSHROOM_ISLAND);
        }
        return Biome::getBiome($detail > 0.35 ? Biome::FOREST_HILLS : Biome::PLAINS);
    }

    public function init(ChunkManager $level, Random $random){
        $this->level = $level;
        $this->random = $random;
        $seed = $level->getSeed();

        // Independent low-, medium- and high-frequency fields.
        $random->setSeed($seed);
        $this->continentNoise = new Perlin($random, 3, 0.52, 1 / 1500);
        $this->warpXNoise = new Perlin($random, 2, 0.50, 1 / 620);
        $this->warpZNoise = new Perlin($random, 2, 0.50, 1 / 620);
        $this->mountainRegionNoise = new Perlin($random, 3, 0.52, 1 / 720);
        // Long-wavelength, domain-warped fields organize mountain masses into
        // elongated ranges instead of isolated circular mountain patches.
        $this->mountainChainNoise = new Perlin($random, 3, 0.52, 1 / 1180);
        $this->mountainChainWarpNoise = new Perlin($random, 2, 0.50, 1 / 520);
        $this->ridgeNoise = new Perlin($random, 4, 0.52, 1 / 245);
        $this->mountainDetailNoise = new Perlin($random, 3, 0.50, 1 / 82);
        $this->plainNoise = new Perlin($random, 4, 0.50, 1 / 190);
        $this->erosionNoise = new Perlin($random, 3, 0.50, 1 / 360);
        $this->riverNoise = new Perlin($random, 2, 0.50, 1 / 310);
        $this->riverWarpNoise = new Perlin($random, 2, 0.50, 1 / 880);
        $this->lakeNoise = new Perlin($random, 2, 0.50, 1 / 430);
        $this->lakeRegionNoise = new Perlin($random, 2, 0.50, 1 / 690);
        $this->temperatureNoise = new Perlin($random, 2, 0.50, 1 / 1900);
        $this->rainfallNoise = new Perlin($random, 2, 0.50, 1 / 1700);
        $this->caveNoise = new Perlin($random, 1, 0.50, 1 / 54);

        $random->setSeed($seed);
        $this->selector = new BiomeSelector($random, function($temperature, $rainfall){
            if($rainfall < 0.25){
                return $temperature > 0.65 ? Biome::DESERT : Biome::PLAINS;
            }elseif($rainfall < 0.48){
                return $temperature < 0.25 ? Biome::ICE_PLAINS : Biome::PLAINS;
            }elseif($rainfall < 0.72){
                if($temperature < 0.25){
                    return Biome::TAIGA;
                }elseif($temperature > 0.75){
                    return Biome::BIRCH_FOREST;
                }
                return Biome::FOREST;
            }
            if($temperature < 0.28){
                return Biome::MOUNTAINS;
            }elseif($temperature > 0.72){
                return Biome::SWAMP;
            }
            return Biome::FOREST;
        }, Biome::getBiome(Biome::PLAINS));

        foreach([
            Biome::OCEAN, Biome::PLAINS, Biome::DESERT, Biome::MOUNTAINS,
            Biome::FOREST, Biome::TAIGA, Biome::SWAMP, Biome::RIVER,
            Biome::ICE_PLAINS, Biome::SMALL_MOUNTAINS, Biome::BIRCH_FOREST,
            Biome::FROZEN_OCEAN, Biome::FROZEN_RIVER, Biome::ICE_MOUNTAINS,
            Biome::MUSHROOM_ISLAND, Biome::MUSHROOM_SHORE, Biome::BEACH,
            Biome::DESERT_HILLS, Biome::FOREST_HILLS, Biome::TAIGA_HILLS,
            Biome::EXTREME_HILLS_EDGE, Biome::JUNGLE, Biome::JUNGLE_HILLS,
            Biome::JUNGLE_EDGE, Biome::DEEP_OCEAN, Biome::STONE_BEACH,
            Biome::COLD_BEACH, Biome::BIRCH_FOREST_HILLS, Biome::ROOFED_FOREST,
            Biome::COLD_TAIGA, Biome::COLD_TAIGA_HILLS, Biome::MEGA_TAIGA,
            Biome::MEGA_TAIGA_HILLS, Biome::EXTREME_HILLS_PLUS, Biome::SAVANNA,
            Biome::SAVANNA_PLATEAU, Biome::MESA, Biome::MESA_PLATEAU,
            Biome::MESA_PLATEAU_F
        ] as $biomeId){
            $this->selector->addBiome(Biome::getBiome($biomeId));
        }
        $this->selector->recalculate();

        $this->generationPopulators[] = new GroundCover();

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

    /**
     * Calculates a continuous terrain height from absolute world coordinates.
     * The same coordinates always produce the same result on every chunk edge.
     */
    private function getRawTerrainColumn($worldX, $worldZ){
        $warpX = $this->warpXNoise->noise2D($worldX, $worldZ, true) * 105.0;
        $warpZ = $this->warpZNoise->noise2D($worldX, $worldZ, true) * 105.0;
        $x = $worldX + $warpX;
        $z = $worldZ + $warpZ;

        $continent = $this->continentNoise->noise2D($x, $z, true);
        $land = self::smoothStep(-0.075, 0.105, $continent);

        // Broad continental shelves, coastal plains and inland elevation.
        $height = 43.0 + 17.0 * $land + max(0.0, $continent) * 72.0;

        $mountainRegion = self::smoothStep(-0.015, 0.115,
            $this->mountainRegionNoise->noise2D($x, $z, true));

        // Warp the range field at a continental scale, then stretch it along
        // two intersecting directions. This creates connected mountain belts
        // with varied orientations rather than a repeated one-axis pattern.
        $chainWarpX = $this->mountainChainWarpNoise->noise2D($x, $z, true) * 185.0;
        $chainWarpZ = $this->mountainChainWarpNoise->noise2D($x + 913.0, $z - 617.0, true) * 185.0;
        $chainX = $x + $chainWarpX;
        $chainZ = $z + $chainWarpZ;
        $rangeA = $this->mountainChainNoise->noise2D($chainX * 0.58, $chainZ * 1.62, true);
        $rotatedX = $chainX * 0.819 - $chainZ * 0.574;
        $rotatedZ = $chainX * 0.574 + $chainZ * 0.819;
        $rangeB = $this->mountainChainNoise->noise2D($rotatedX * 0.58, $rotatedZ * 1.62, true);
        $rangeField = max($rangeA, $rangeB);
        $rangeContinuity = self::smoothStep(-0.20, 0.28, $rangeField);
        $mountainRegion *= 0.48 + 0.52 * $rangeContinuity;

        $ridgeSample = abs($this->ridgeNoise->noise2D($x, $z, true));
        $ridge = pow(self::clamp(1.0 - $ridgeSample * 2.8, 0.0, 1.0), 1.65);
        $mountainDetail = $this->mountainDetailNoise->noise2D($worldX, $worldZ, true);
        $mountainRelief = $mountainRegion * (12.0 + $ridge * 42.0 + $mountainDetail * 8.0);
        $height += $mountainRelief;

        // Lower, broad foothills connect mountain belts to surrounding plains.
        $foothillMask = self::smoothStep(0.12, 0.62, $mountainRegion);
        $foothillNoise = $this->erosionNoise->noise2D($worldX * 0.72, $worldZ * 0.72, true);
        $height += $foothillMask * (4.0 + max(0.0, $foothillNoise) * 9.0);

        // Rolling lowlands, foothills and broad erosion forms.
        $height += $this->plainNoise->noise2D($worldX, $worldZ, true) * (5.0 + 8.0 * $land);
        $height += $this->erosionNoise->noise2D($worldX, $worldZ, true) * (5.0 + 7.0 * $mountainRegion);

        // A second low-frequency warp bends river channels over long distances.
        // Both offsets use absolute coordinates, so river paths remain seamless
        // across chunk borders and reproducible for the same world seed.
        $riverWarpX = $this->riverWarpNoise->noise2D($x, $z, true) * 92.0;
        $riverWarpZ = $this->riverWarpNoise->noise2D($x + 731.0, $z - 419.0, true) * 92.0;
        $riverX = $x + $riverWarpX;
        $riverZ = $z + $riverWarpZ;
        $riverValue = abs($this->riverNoise->noise2D($riverX, $riverZ, true));
        $riverStrength = (1.0 - self::smoothStep(0.012, 0.052, $riverValue)) * $land;

        // Enclosed lowland basins form lakes. River channels are allowed to
        // cross the basins and are carved afterwards, creating visible outlets
        // and a more natural connection between rivers and lakes.
        $lakeValue = abs($this->lakeNoise->noise2D($x, $z, true));
        $lakeRegion = self::smoothStep(-0.18, 0.24,
            $this->lakeRegionNoise->noise2D($worldX, $worldZ, true));
        $lakeStrength = (1.0 - self::smoothStep(0.025, 0.085, $lakeValue)) * $lakeRegion;
        $lakeStrength *= $land;
        if($height > 67.0 and $height < 94.0 and $mountainRegion < 0.58){
            $lakeStrength *= self::smoothStep(0.40, 0.70, $land);
            $lakeBed = 58.0 + $this->plainNoise->noise2D($worldX, $worldZ, true) * 1.5;
            $height = $height * (1.0 - $lakeStrength) + $lakeBed * $lakeStrength;
        }else{
            $lakeStrength = 0.0;
        }

        // Carve the river after lake shaping so a channel can connect a lake
        // basin to the surrounding drainage field instead of ending at its rim.
        if($riverStrength > 0.0){
            $riverBed = 54.0 + $this->plainNoise->noise2D($worldX, $worldZ, true) * 2.0;
            $height = $height * (1.0 - $riverStrength) + $riverBed * $riverStrength;
        }

        $height = self::clamp($height, 6.0, 116.0);

        // Climate fields are deliberately independent from elevation noise.
        $temperature = self::clamp(
            0.50 + $this->temperatureNoise->noise2D($worldX, $worldZ, true) * 0.32
            + (64.0 - $height) / 300.0,
            0.0, 1.0
        );
        $rainfall = self::clamp(
            0.50 + $this->rainfallNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );

        $isBeach = false;
        if($height < self::WATER_HEIGHT - 3){
            if($temperature < 0.22){
                $biome = Biome::getBiome(Biome::FROZEN_OCEAN);
            }elseif($height < 39.0){
                $biome = Biome::getBiome(Biome::DEEP_OCEAN);
            }else{
                $biome = Biome::getBiome(Biome::OCEAN);
            }
        }elseif($riverStrength > 0.72){
            $biome = Biome::getBiome($temperature < 0.22 ? Biome::FROZEN_RIVER : Biome::RIVER);
        }else{
            $isBeach = ($height >= self::WATER_HEIGHT - 4 and $height <= self::WATER_HEIGHT + 4
                and $land > 0.20 and $land < 0.88);
            if($isBeach){
                if($temperature > 0.72 and $this->lakeRegionNoise->noise2D($worldX, $worldZ, true) > 0.84){
                    $biome = Biome::getBiome(Biome::MUSHROOM_SHORE);
                }elseif($temperature < 0.22){
                    $biome = Biome::getBiome(Biome::COLD_BEACH);
                }elseif($mountainRegion > 0.48){
                    $biome = Biome::getBiome(Biome::STONE_BEACH);
                }else{
                    $biome = Biome::getBiome(Biome::BEACH);
                }
            }else{
                $biome = $this->getClimateBiome($temperature, $rainfall, $mountainRegion, $height, $worldX, $worldZ);
            }
        }

        return [
            // Keep sub-block precision through the smoothing pass. Rounding
            // every raw column first creates quantized terraces on long slopes.
            "height" => self::clamp($height, 6.0, 116.0),
            "biome" => $biome,
            "beach" => $isBeach
        ];
    }

    /**
     * Smooths the raw height field with an absolute-coordinate 3x3 Gaussian
     * kernel using immediately adjacent world columns. Keeping raw heights
     * fractional until after filtering avoids quantized, terrace-like slopes.
     * Absolute-coordinate sampling keeps the result identical across chunks.
     */
    private function getTerrainColumn($worldX, $worldZ){
        $center = $this->getRawTerrainColumn($worldX, $worldZ);
        $weightedHeight = $center["height"] * 4.0;
        $totalWeight = 4.0;

        for($dx = -1; $dx <= 1; ++$dx){
            for($dz = -1; $dz <= 1; ++$dz){
                if($dx === 0 and $dz === 0){
                    continue;
                }

                $weight = ($dx === 0 or $dz === 0) ? 2.0 : 1.0;
                // One-block spacing prevents the filter from skipping over
                // intermediate slope changes and producing broad stair steps.
                $sample = $this->getRawTerrainColumn($worldX + $dx, $worldZ + $dz);
                $weightedHeight += $sample["height"] * $weight;
                $totalWeight += $weight;
            }
        }

        $height = (int) round($weightedHeight / $totalWeight);
        $center["height"] = (int) self::clamp($height, 6, 116);

        // Re-evaluate the shallow beach marker after smoothing so sand follows
        // the final surface instead of the unsmoothed source column.
        $center["beach"] = ($center["height"] >= self::WATER_HEIGHT - 4
            and $center["height"] <= self::WATER_HEIGHT + 4
            and $center["biome"]->getId() !== Biome::OCEAN
            and $center["biome"]->getId() !== Biome::RIVER);

        return $center;
    }

    public function generateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x5f3759df ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;
        $surfaceHeights = [];
        $beachColumns = [];

        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $column = $this->getTerrainColumn($worldX, $worldZ);
                $surfaceY = $column["height"];
                $biome = $column["biome"];
                $surfaceHeights[$x][$z] = $surfaceY;
                $beachColumns[$x][$z] = $column["beach"];
                $chunk->setBiomeId($x, $z, $biome->getId());
                $color = $biome->getColor();
                $chunk->setBiomeColor($x, $z, ($color >> 16) & 0xff, ($color >> 8) & 0xff, $color & 0xff);

                // Solid columns are built from bedrock upward: no detached
                // floating terrain, missing grid samples or vertical pillars.
                $chunk->setBlockId($x, 0, $z, Block::BEDROCK);
                for($y = self::WORLD_MIN_Y; $y <= $surfaceY; ++$y){
                    $blockId = Block::STONE;
                    if($y > 5 and $y < $surfaceY - 4){
                        $cave = abs($this->caveNoise->noise3D($worldX, $y, $worldZ, true));
                        if($cave < 0.035){
                            $blockId = Block::AIR;
                        }
                    }
                    $chunk->setBlockId($x, $y, $z, $blockId);
                }

                if($surfaceY < self::WATER_HEIGHT){
                    for($y = $surfaceY + 1; $y <= self::WATER_HEIGHT; ++$y){
                        $chunk->setBlockId($x, $y, $z, Block::STILL_WATER);
                    }
                }
            }
        }

        foreach($this->generationPopulators as $populator){
            $populator->populate($this->level, $chunkX, $chunkZ, $this->random);
        }

        // Apply a shallow sand layer after ground-cover population without
        // introducing a biome ID unknown to the PE 0.14 biome registry.
        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                if(!empty($beachColumns[$x][$z])){
                    $surfaceY = $surfaceHeights[$x][$z];
                    for($depth = 0; $depth < 4 and $surfaceY - $depth > 0; ++$depth){
                        $chunk->setBlockId($x, $surfaceY - $depth, $z, Block::SAND);
                    }
                }
            }
        }
    }

    public function populateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x5f3759df ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());

        foreach($this->populators as $populator){
            if($populator instanceof Ore and $this->level instanceof Level and !$this->level->getServer()->generateOresEnabled){
                continue;
            }
            $populator->populate($this->level, $chunkX, $chunkZ, $this->random);
        }

        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $biome = Biome::getBiome($chunk->getBiomeId(7, 7));
        $biome->populateChunk($this->level, $chunkX, $chunkZ, $this->random);
    }

    public function getSpawn(){
        return new Vector3(127.5, 82, 127.5);
    }
}
