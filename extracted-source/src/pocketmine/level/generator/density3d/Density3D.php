<?php

/*
 * TerraCore full volumetric 3D terrain generator.
 *
 * Terrain shape, geological distortion, erosion and caves are sampled as 3D
 * density fields in absolute world coordinates. Shared climate and hydrology
 * fields guide landforms; no 2D height map is used.
 */

namespace pocketmine\level\generator\density3d;

use pocketmine\block\Block;
use pocketmine\block\CoalOre;
use pocketmine\block\DiamondOre;
use pocketmine\block\Dirt;
use pocketmine\block\GoldOre;
use pocketmine\block\Gravel;
use pocketmine\block\IronOre;
use pocketmine\block\LapisOre;
use pocketmine\block\RedstoneOre;
use pocketmine\block\Sapling;
use pocketmine\block\Stone;
use pocketmine\level\ChunkManager;
use pocketmine\level\Level;
use pocketmine\level\SimpleChunkManager;
use pocketmine\level\generator\biome\Biome;
use pocketmine\level\generator\Generator;
use pocketmine\level\generator\noise\Perlin;
use pocketmine\level\generator\object\Tree as ObjectTree;
use pocketmine\level\generator\object\OreType;
use pocketmine\level\generator\populator\GroundCover;
use pocketmine\level\generator\populator\Ore;
use pocketmine\level\generator\structure\VanillaStructureTemplates;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;

class Density3D extends Generator{

    const NAME = "Density3D";
    const WATER_HEIGHT = 62;
    const HYDROLOGY_CELL_SIZE = 8;
    // A larger catchment window and longer D8 traces connect tributaries
    // across multiple terrain cells instead of producing isolated short cuts.
    const HYDROLOGY_ACCUMULATION_RADIUS = 6;
    const HYDROLOGY_MAX_FLOW_STEPS = 32;
    const RIVER_SAMPLE_SPACING = 4;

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
    private $mountainReliefNoise;
    /** @var Perlin */
    private $continentalVolumeNoise;
    /** @var Perlin */
    private $mountainVolumeNoise;
    /** @var Perlin */
    private $ridgeVolumeNoise;
    /** @var Perlin */
    private $erosionVolumeNoise;
    /** @var Perlin */
    private $biomeVariantNoise;
    /** @var Perlin */
    private $terrainWarpNoiseY;
    /** @var PowerNukkitXClimateSpline */
    private $powerNukkitXClimateSpline;
    /** @var PowerNukkitXOffsetSpline */
    private $powerNukkitXOffsetSpline;
    /** @var Perlin */
    private $erosionNoise;
    /** @var Perlin */
    private $rockNoise;
    /** @var Perlin */
    private $rockBandNoise;
    /** @var Perlin */
    private $warpNoiseX;
    /** @var Perlin */
    private $warpNoiseZ;

    /** @var Perlin */
    private $caveNoise;
    /** @var Perlin */
    private $caveDetailNoise;
    /** @var Perlin */
    private $caveTunnelNoise;
    /** @var Perlin */
    private $caveChamberNoise;
    /** @var Perlin */
    private $undergroundWaterNoise;
    /** @var Perlin */
    private $aquiferLevelNoise;
    /** @var Perlin */
    private $aquiferBarrierNoise;
    /** @var Perlin */
    private $aquiferPressureNoise;
    /** @var Perlin */
    private $aquiferLavaNoise;

    /** @var Perlin */
    private $riverNoise;
    /** @var Perlin */
    private $riverBranchNoise;
    /** @var Perlin */
    private $lakeNoise;

    /** @var array */
    private $hydrologyHeightCache = [];
    /** @var array */
    private $hydrologyFlowCache = [];
    /** @var array */
    private $hydrologyAccumulationCache = [];
    /** @var array */
    private $riverSampleCache = [];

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

    /**
     * Reads world-generation toggles consistently in synchronous Level
     * generation and asynchronous SimpleChunkManager workers.
     *
     * @param string $option caves, ores or trees
     */
    private function isGenerationOptionEnabled($option, $default = true) : bool{
        if($this->level instanceof Level){
            $server = $this->level->getServer();
            switch($option){
                case "caves":
                    return (bool) $server->generateCavesEnabled;
                case "ores":
                    return (bool) $server->generateOresEnabled;
                case "trees":
                    return (bool) $server->generateTreesEnabled;
            }
        }elseif($this->level instanceof SimpleChunkManager){
            return $this->level->isGenerationOptionEnabled($option, $default);
        }

        return (bool) $default;
    }

    public function init(ChunkManager $level, Random $random){
        $this->level = $level;
        $this->random = $random;
        $this->hydrologyHeightCache = [];
        $this->hydrologyFlowCache = [];
        $this->hydrologyAccumulationCache = [];
        $this->riverSampleCache = [];
        $random->setSeed($level->getSeed());

        /*
         * The warp fields bend the continental and mountain fields in all
         * three axes. Their vertical scale is deliberately non-zero so the
         * result remains volumetric instead of becoming a warped 2D map.
         */
        $this->warpNoiseX = new Perlin($random, 3, 0.50, 1 / 470);
        $this->warpNoiseZ = new Perlin($random, 3, 0.50, 1 / 510);
        $this->continentNoise = new Perlin($random, 5, 0.52, 1 / 1250);
        $this->mountainNoise = new Perlin($random, 5, 0.52, 1 / 690);
        $this->ridgeNoise = new Perlin($random, 4, 0.50, 1 / 285);
        $this->detailNoise = new Perlin($random, 4, 0.50, 1 / 82);
        $this->erosionNoise = new Perlin($random, 4, 0.50, 1 / 390);
        $this->rockNoise = new Perlin($random, 3, 0.50, 1 / 185);
        $this->rockBandNoise = new Perlin($random, 4, 0.50, 1 / 105);

        $this->caveNoise = new Perlin($random, 3, 0.50, 1 / 82);
        $this->caveDetailNoise = new Perlin($random, 2, 0.50, 1 / 37);
        $this->caveTunnelNoise = new Perlin($random, 3, 0.50, 1 / 165);
        $this->caveChamberNoise = new Perlin($random, 3, 0.50, 1 / 225);
        $this->undergroundWaterNoise = new Perlin($random, 3, 0.50, 1 / 145);

        /*
         * Legacy river fields remain initialized to preserve the established
         * random stream for older world features. D8 drainage now defines
         * channels; the lake field continues to carve enclosed basins.
         */
        $this->riverNoise = new Perlin($random, 3, 0.50, 1 / 315);
        $this->riverBranchNoise = new Perlin($random, 3, 0.50, 1 / 455);
        $this->lakeNoise = new Perlin($random, 3, 0.50, 1 / 430);

        // Climate fields shape broad landforms and biome identity.
        $this->temperatureNoise = new Perlin($random, 3, 0.50, 1 / 1900);
        $this->rainfallNoise = new Perlin($random, 3, 0.50, 1 / 1700);

        // Aquifer fields are appended after legacy noise initialization so
        // existing terrain noise offsets retain their established seed stream.
        $this->aquiferLevelNoise = new Perlin($random, 3, 0.50, 1 / 620);
        $this->aquiferBarrierNoise = new Perlin($random, 3, 0.50, 1 / 104);
        $this->aquiferPressureNoise = new Perlin($random, 2, 0.50, 1 / 185);
        // Appended to preserve the seeded offsets of all existing terrain fields.
        $this->aquiferLavaNoise = new Perlin($random, 3, 0.50, 1 / 96);

        // A dedicated volumetric mountain field adds broad, smooth X/Y/Z relief.
        // It is appended to preserve all previously established seeded fields.
        $this->mountainReliefNoise = new Perlin($random, 4, 0.50, 1 / 155);

        // Independent volumetric fields are appended after all legacy fields so
        // established noise offsets remain stable for existing world seeds.
        // Their Y frequencies are intentionally non-zero and independently
        // scaled: landforms are isosurfaces in XYZ, not 2D height maps with
        // decorative vertical noise.
        $this->continentalVolumeNoise = new Perlin($random, 4, 0.52, 1 / 700);
        $this->mountainVolumeNoise = new Perlin($random, 5, 0.52, 1 / 390);
        $this->ridgeVolumeNoise = new Perlin($random, 4, 0.50, 1 / 220);
        $this->erosionVolumeNoise = new Perlin($random, 3, 0.50, 1 / 115);
        $this->biomeVariantNoise = new Perlin($random, 3, 0.50, 1 / 520);
        // Appended so existing world-seed noise streams remain unchanged.
        // This field bends the vertical sampling axis as well as the existing
        // horizontal warp, making the density domain genuinely warped in XYZ.
        $this->terrainWarpNoiseY = new Perlin($random, 3, 0.50, 1 / 520);
        $this->powerNukkitXClimateSpline = new PowerNukkitXClimateSpline();
        $this->powerNukkitXOffsetSpline = new PowerNukkitXOffsetSpline();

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
     * Returns a gently distorted sample position. The warp depends on X, Y
     * and Z, allowing mountain belts and continental margins to bend through
     * the volume rather than being projected from a 2D height field.
     *
     * @return float[]
     */
    private function getWarpedCoordinates($x, $y, $z){
        $warpX = $this->warpNoiseX->noise3D($x, $y * 0.18, $z, true) * 82.0;
        $warpZ = $this->warpNoiseZ->noise3D($x + 137.0, $y * 0.16, $z - 91.0, true) * 82.0;

        return [$x + $warpX, $z + $warpZ];
    }

    /**
     * Stores deterministic hydrology samples in a bounded per-generator cache.
     * The cache is local to each generation worker and never changes results.
     */
    private function rememberHydrologyValue(array &$cache, $key, $value){
        $cache[$key] = $value;
        if(count($cache) > 32768){
            reset($cache);
            $oldestKey = key($cache);
            if($oldestKey !== null){
                unset($cache[$oldestKey]);
            }
        }

        return $value;
    }

    /**
     * Returns a coarse landform elevation for a hydrology cell. It uses the
     * same continentalness, peaks/valleys and erosion fields as terrain
     * density, but samples only the broad fields to keep watershed analysis
     * much cheaper than scanning every vertical block column.
     */
    private function getHydrologyBaseHeight($cellX, $cellZ){
        $key = $cellX . ":" . $cellZ;
        if(isset($this->hydrologyHeightCache[$key])){
            return $this->hydrologyHeightCache[$key];
        }

        $worldX = $cellX * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
        $worldZ = $cellZ * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
        $coordinates = $this->getWarpedCoordinates($worldX, self::WATER_HEIGHT, $worldZ);
        $sampleX = $coordinates[0];
        $sampleZ = $coordinates[1];

        // Sample continentalness from the same volumetric field that shapes
        // the terrain. A fixed sea-level slice selects broad ocean/land biomes,
        // while each block samples a different Y coordinate for the final
        // density surface.
        $continentalness = $this->continentalVolumeNoise->noise3D(
            $sampleX, self::WATER_HEIGHT * 3.0, $sampleZ, true
        );
        $peaks = $this->mountainNoise->noise2D($sampleX, $sampleZ, true);
        $weirdness = $this->ridgeNoise->noise2D($sampleX, $sampleZ, true);
        $erosion = $this->erosionNoise->noise2D($sampleX, $sampleZ, true);
        $peaksAndValleys = 1.0 - 2.0 * abs($weirdness);

        $climate = [
            "sampleX" => $sampleX,
            "sampleZ" => $sampleZ,
            "continentalness" => $continentalness,
            "erosion" => $erosion,
            "weirdness" => $weirdness,
            "peaks" => $peaks,
            "peaksAndValleys" => 1.0 - 2.0 * abs($weirdness),
            // Hydrology samples the terrain surface without recursively asking
            // the river field to calculate itself.
            "riverStrength" => 0.0,
            "lakeStrength" => 0.0
        ];
        $climate = $this->addTerrainSplineFields($climate);

        // Drainage elevations come from the same 3D density isosurface as
        // generated blocks, not a separate 2D approximation. Coarse vertical
        // probes locate the surface; a short local refinement finds the exact
        // first air boundary while keeping the watershed grid practical.
        $height = 0;
        $lastSolidY = 0;
        for($sampleY = 1; $sampleY <= 127; $sampleY += 4){
            if($this->getDensity($worldX, $sampleY, $worldZ, $climate) > 0.0){
                $lastSolidY = $sampleY;
                continue;
            }

            $refineStart = max(1, $sampleY - 3);
            for($refineY = $refineStart; $refineY <= $sampleY; ++$refineY){
                if($this->getDensity($worldX, $refineY, $worldZ, $climate) <= 0.0){
                    $height = max(0, $refineY - 1);
                    break 2;
                }
                $lastSolidY = $refineY;
            }
        }
        if($height === 0 and $lastSolidY > 0){
            // Probe the final two vertical blocks as the coarse stride ends at
            // Y=125; this prevents high plateaus from being truncated there.
            for($refineY = $lastSolidY + 1; $refineY <= 127; ++$refineY){
                if($this->getDensity($worldX, $refineY, $worldZ, $climate) <= 0.0){
                    $height = $refineY - 1;
                    break;
                }
                $lastSolidY = $refineY;
            }
            if($height === 0){
                $height = $lastSolidY;
            }
        }

        return $this->rememberHydrologyValue($this->hydrologyHeightCache, $key, $height);
    }

    /**
     * Adds a tiny coordinate-derived rank to resolve perfectly flat cells
     * without introducing loops or dependence on chunk generation order.
     */
    private function getHydrologyRankedHeight($cellX, $cellZ){
        $hash = (float) sprintf("%u", crc32($cellX . ":" . $cellZ));
        return $this->getHydrologyBaseHeight($cellX, $cellZ) + ($hash / 4294967295.0) * 0.0001;
    }

    /**
     * D8 flow direction: each coarse cell drains to its lowest of eight
     * neighbors. Strictly decreasing ranked height guarantees an acyclic
     * drainage graph, including on broad nearly-flat terrain.
     *
     * @return array|null
     */
    private function getHydrologyFlowDirection($cellX, $cellZ){
        $key = $cellX . ":" . $cellZ;
        if(array_key_exists($key, $this->hydrologyFlowCache)){
            return $this->hydrologyFlowCache[$key];
        }

        $currentHeight = $this->getHydrologyRankedHeight($cellX, $cellZ);
        $lowestHeight = $currentHeight;
        $bestDirection = null;
        $directions = [
            [-1, -1], [0, -1], [1, -1],
            [-1, 0],           [1, 0],
            [-1, 1],  [0, 1],  [1, 1]
        ];

        foreach($directions as $direction){
            $nextX = $cellX + $direction[0];
            $nextZ = $cellZ + $direction[1];
            $height = $this->getHydrologyRankedHeight($nextX, $nextZ);
            if($height < $lowestHeight){
                $lowestHeight = $height;
                $bestDirection = $direction;
            }
        }

        return $this->rememberHydrologyValue($this->hydrologyFlowCache, $key, $bestDirection);
    }

    /**
     * Estimates local flow accumulation by tracing deterministic upstream
     * cells through the D8 drainage graph. The fixed source window is centered
     * on the queried cell, so adjacent chunks calculate exactly the same value
     * for their shared border cells.
     */
    private function getHydrologyAccumulation($targetX, $targetZ){
        $key = $targetX . ":" . $targetZ;
        if(isset($this->hydrologyAccumulationCache[$key])){
            return $this->hydrologyAccumulationCache[$key];
        }

        $radius = self::HYDROLOGY_ACCUMULATION_RADIUS;
        $accumulation = 0.0;

        for($sourceX = $targetX - $radius; $sourceX <= $targetX + $radius; ++$sourceX){
            for($sourceZ = $targetZ - $radius; $sourceZ <= $targetZ + $radius; ++$sourceZ){
                $worldX = $sourceX * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                $worldZ = $sourceZ * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                $humidity = self::clamp(
                    0.50 + $this->rainfallNoise->noise2D($worldX, $worldZ, true) * 0.34,
                    0.0, 1.0
                );
                $weight = 0.35 + $humidity * 0.65;

                $flowX = $sourceX;
                $flowZ = $sourceZ;
                for($step = 0; $step <= self::HYDROLOGY_MAX_FLOW_STEPS; ++$step){
                    if($flowX === $targetX and $flowZ === $targetZ){
                        $accumulation += $weight;
                        break;
                    }

                    if($step === self::HYDROLOGY_MAX_FLOW_STEPS){
                        break;
                    }

                    $direction = $this->getHydrologyFlowDirection($flowX, $flowZ);
                    if($direction === null){
                        break;
                    }

                    $flowX += $direction[0];
                    $flowZ += $direction[1];
                }
            }
        }

        return $this->rememberHydrologyValue($this->hydrologyAccumulationCache, $key, $accumulation);
    }

    /**
     * Calculates horizontal distance from a point to a line segment between
     * two neighboring hydrology-cell centers.
     */
    private function getSegmentDistance($x, $z, $startX, $startZ, $endX, $endZ){
        $deltaX = $endX - $startX;
        $deltaZ = $endZ - $startZ;
        $lengthSquared = $deltaX * $deltaX + $deltaZ * $deltaZ;
        if($lengthSquared <= 0.0){
            return sqrt(($x - $startX) * ($x - $startX) + ($z - $startZ) * ($z - $startZ));
        }

        $projection = (($x - $startX) * $deltaX + ($z - $startZ) * $deltaZ) / $lengthSquared;
        $projection = self::clamp($projection, 0.0, 1.0);
        $nearestX = $startX + $projection * $deltaX;
        $nearestZ = $startZ + $projection * $deltaZ;

        return sqrt(($x - $nearestX) * ($x - $nearestX) + ($z - $nearestZ) * ($z - $nearestZ));
    }

    /**
     * Converts accumulated D8 runoff into a continuous channel field. Channels
     * follow downslope cell-to-cell segments and widen with contributing area.
     */
    private function getRiverHorizontalStrength($x, $z){
        $cellX = (int) floor($x / self::HYDROLOGY_CELL_SIZE);
        $cellZ = (int) floor($z / self::HYDROLOGY_CELL_SIZE);
        $bestStrength = 0.0;

        for($offsetX = -1; $offsetX <= 1; ++$offsetX){
            for($offsetZ = -1; $offsetZ <= 1; ++$offsetZ){
                $riverCellX = $cellX + $offsetX;
                $riverCellZ = $cellZ + $offsetZ;
                $accumulation = $this->getHydrologyAccumulation($riverCellX, $riverCellZ);
                if($accumulation < 5.0){
                    continue;
                }

                $direction = $this->getHydrologyFlowDirection($riverCellX, $riverCellZ);
                if($direction === null){
                    continue;
                }

                $startX = $riverCellX * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                $startZ = $riverCellZ * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                $endX = ($riverCellX + $direction[0]) * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                $endZ = ($riverCellZ + $direction[1]) * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;

                // Broader banks avoid narrow, canyon-like cuts on PE 0.14 terrain.
                $width = 2.40 + min(4.80, sqrt(max(0.0, $accumulation - 4.0)) * 0.80);
                $startHeight = $this->getHydrologyBaseHeight($riverCellX, $riverCellZ);
                $endCellX = $riverCellX + $direction[0];
                $endCellZ = $riverCellZ + $direction[1];
                $endHeight = $this->getHydrologyBaseHeight($endCellX, $endCellZ);
                $isRiverMouth = $startHeight > self::WATER_HEIGHT and $endHeight < self::WATER_HEIGHT;

                // Confluences carry more water. At the coast, the channel
                // widens and fans into two short distributaries on submerged
                // cells, producing a small delta without inventing blocks.
                if($isRiverMouth and $accumulation >= 8.0){
                    $width += min(2.4, sqrt($accumulation) * 0.35);
                }

                $distance = $this->getSegmentDistance($x, $z, $startX, $startZ, $endX, $endZ);
                $flowFactor = self::clamp(($accumulation - 3.0) / 8.0, 0.45, 1.0);
                if($distance < $width){
                    $falloff = 1.0 - ($distance / $width);
                    $bestStrength = max($bestStrength, $falloff * $flowFactor);
                }

                if($isRiverMouth and $accumulation >= 8.0){
                    $perpendicularX = -$direction[1];
                    $perpendicularZ = $direction[0];
                    foreach([-1, 1] as $side){
                        $branchCellX = $endCellX + $perpendicularX * $side;
                        $branchCellZ = $endCellZ + $perpendicularZ * $side;
                        if($this->getHydrologyBaseHeight($branchCellX, $branchCellZ) >= self::WATER_HEIGHT + 2.0){
                            continue;
                        }

                        $branchEndX = $branchCellX * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                        $branchEndZ = $branchCellZ * self::HYDROLOGY_CELL_SIZE + self::HYDROLOGY_CELL_SIZE * 0.5;
                        $branchWidth = max(0.75, $width * 0.28);
                        $branchDistance = $this->getSegmentDistance(
                            $x,
                            $z,
                            $endX,
                            $endZ,
                            $branchEndX,
                            $branchEndZ
                        );
                        if($branchDistance < $branchWidth){
                            $branchFalloff = 1.0 - ($branchDistance / $branchWidth);
                            $bestStrength = max($bestStrength, $branchFalloff * $flowFactor * 0.72);
                        }
                    }
                }
            }
        }

        return $bestStrength;
    }

    /**
     * Samples the expensive D8 river field on a four-block lattice and
     * bilinearly interpolates between cached samples. Hydrology remains
     * deterministic in absolute world coordinates while avoiding repeated
     * watershed evaluation for every column in a chunk.
     */
    private function getCachedRiverHorizontalStrength($x, $z){
        $spacing = self::RIVER_SAMPLE_SPACING;
        $gridX = (int) floor($x / $spacing);
        $gridZ = (int) floor($z / $spacing);
        $fractionX = ($x - $gridX * $spacing) / $spacing;
        $fractionZ = ($z - $gridZ * $spacing) / $spacing;

        $sample = function($sampleGridX, $sampleGridZ) use ($spacing){
            $key = $sampleGridX . ":" . $sampleGridZ;
            if(!array_key_exists($key, $this->riverSampleCache)){
                $this->rememberHydrologyValue(
                    $this->riverSampleCache,
                    $key,
                    $this->getRiverHorizontalStrength($sampleGridX * $spacing, $sampleGridZ * $spacing)
                );
            }
            return $this->riverSampleCache[$key];
        };

        $northWest = $sample($gridX, $gridZ);
        $northEast = $sample($gridX + 1, $gridZ);
        $southWest = $sample($gridX, $gridZ + 1);
        $southEast = $sample($gridX + 1, $gridZ + 1);
        $north = $northWest + ($northEast - $northWest) * $fractionX;
        $south = $southWest + ($southEast - $southWest) * $fractionX;

        return $north + ($south - $north) * $fractionZ;
    }

    /**
     * D8 drainage-based river strength. The vertical profile keeps the river
     * valley volumetric while the horizontal centerline stays identical for
     * every Y sample in a world column.
     */
    private function getRiverStrength($x, $y, $z){
        $horizontal = $this->getCachedRiverHorizontalStrength($x, $z);
        if($horizontal <= 0.0){
            return 0.0;
        }

        return $horizontal * self::clamp((84.0 - $y) / 22.0, 0.0, 1.0);
    }

    /**
     * Samples the lake-basin field once per horizontal column. The source is
     * still a 3D noise slice, while the depth profile in getDensity() gives
     * the basin a continuous floor and avoids per-voxel resampling.
     */
    private function getLakeStrength($x, $z){
        $basin = $this->lakeNoise->noise3D($x, self::WATER_HEIGHT * 0.20, $z, true);
        return self::clamp(($basin - 0.055) / 0.17, 0.0, 1.0);
    }

    /**
     * Samples the shared world-space climate and landform fields once per
     * horizontal column. Terrain density, biome selection, surface rules and
     * fluid placement consume the same values so their borders agree.
     *
     * Temperature and humidity remain horizontal climate selectors, while
     * continentalness is sampled from the shared 3D terrain field at sea level.
     * The final solid/air boundary is always evaluated as an XYZ isosurface.
     *
     * @return array
     */
    private function getClimateSample($worldX, $worldZ){
        $coordinates = $this->getWarpedCoordinates($worldX, self::WATER_HEIGHT, $worldZ);
        $sampleX = $coordinates[0];
        $sampleZ = $coordinates[1];

        $temperature = self::clamp(
            0.50 + $this->temperatureNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );
        $biomeVariant = $this->biomeVariantNoise->noise2D($sampleX, $sampleZ, true);
        $humidity = self::clamp(
            0.50 + $this->rainfallNoise->noise2D($worldX, $worldZ, true) * 0.34,
            0.0, 1.0
        );

        // Use the sea-level slice of the same 3D continental field that
        // controls the solid/air isosurface. This keeps ocean/land biome
        // selection aligned with the actual volumetric terrain.
        $continentalness = $this->continentalVolumeNoise->noise3D(
            $sampleX, self::WATER_HEIGHT * 3.0, $sampleZ, true
        );
        $erosion = $this->erosionNoise->noise2D($sampleX, $sampleZ, true);
        $weirdness = $this->ridgeNoise->noise2D($sampleX, $sampleZ, true);
        $peaks = $this->mountainNoise->noise2D($sampleX, $sampleZ, true);
        $peaksAndValleys = 1.0 - 2.0 * abs($weirdness);
        $riverStrength = $this->getRiverStrength($worldX, self::WATER_HEIGHT, $worldZ);
        // Lake basins are sampled once per horizontal column. Their vertical
        // profile is applied by getDensity(), avoiding one 3D noise call for
        // every Y voxel and keeping water and terrain on the same basin field.
        $lakeStrength = $this->getLakeStrength($sampleX, $sampleZ);

        $climate = [
            "sampleX" => $sampleX,
            "sampleZ" => $sampleZ,
            "temperature" => $temperature,
            "biomeVariant" => $biomeVariant,
            "humidity" => $humidity,
            "continentalness" => $continentalness,
            "erosion" => $erosion,
            "weirdness" => $weirdness,
            "peaks" => $peaks,
            "peaksAndValleys" => $peaksAndValleys,
            "riverStrength" => $riverStrength,
            "lakeStrength" => $lakeStrength
        ];

        return $this->addTerrainSplineFields($climate);
    }

    /**
     * Evaluates climate-only PowerNukkitX spline values once per horizontal
     * column. These values do not depend on Y and must not be recalculated for
     * every voxel in the vertical density scan.
     *
     * @return array
     */
    private function addTerrainSplineFields(array $climate){
        $splineClimate = $climate;
        $splineClimate["continents"] = $climate["continentalness"];
        $splineClimate["ridgesFolded"] = DensityRidgesFolded::apply($climate["weirdness"]);

        $terrainFactor = $this->powerNukkitXClimateSpline->factor($splineClimate) / 5.0;
        $terrainJaggedness = $this->powerNukkitXClimateSpline->jaggedness($splineClimate);
        $terrainOffset = $this->powerNukkitXOffsetSpline->offset($splineClimate);
        $mountainPotential = $climate["peaks"] * 0.76 + $climate["peaksAndValleys"] * 0.24;
        $mountainMask = self::clamp(($mountainPotential + 0.16) * 1.55, 0.0, 1.0);
        $ridgeShape = pow(
            self::clamp(1.0 - abs($climate["weirdness"]), 0.0, 1.0),
            2.05
        ) * (1.0 + $terrainJaggedness * 0.65);

        $climate["terrainFactor"] = $terrainFactor;
        $climate["terrainJaggedness"] = $terrainJaggedness;
        $climate["terrainOffsetBlocks"] = ($terrainOffset - PowerNukkitXOffsetSpline::BASE_OFFSET) * (128.0 / 3.0);
        $climate["mountainMask"] = $mountainMask;
        $climate["ridgeShape"] = $ridgeShape;

        return $climate;
    }

    /**
     * Returns natural stone metadata from 3D geological strata. Granite,
     * diorite and andesite form irregular underground bodies rather than being
     * scattered uniformly through the world by a surface-oriented height test.
     */
    private function getRockMeta($x, $y, $z){
        $lithology = $this->rockNoise->noise3D($x, $y * 0.28, $z, true);
        $strata = $this->rockBandNoise->noise3D($x, $y * 0.74, $z, true);

        if($y < 54 and $lithology > 0.16 and $strata > -0.18){
            return Stone::GRANITE;
        }

        if($strata < -0.24 and $y > 18){
            return Stone::ANDESITE;
        }

        if($lithology < -0.18 and $y > 24){
            return Stone::DIORITE;
        }

        return Stone::NORMAL;
    }

    /**
     * Tests the 3D cave system. Narrow intersecting fields produce long,
     * branching tunnels; a broader chamber field adds occasional large rooms.
     * The original small-cave condition is retained as a secondary feature.
     */
    private function isCaveAt($x, $y, $z){
        $tunnel = abs($this->caveTunnelNoise->noise3D($x, $y * 0.62, $z, true));
        $branch = abs($this->caveNoise->noise3D($x + 61.0, $y * 0.48, $z - 37.0, true));
        $detail = abs($this->caveDetailNoise->noise3D($x, $y * 0.72, $z, true));
        $chamber = $this->caveChamberNoise->noise3D($x, $y * 0.25, $z, true);

        // Reuse the branch field as the chamber boundary. The old cave test
        // evaluated six 3D noise fields for every solid voxel and its broad
        // legacy mask produced oversized connected cavities.
        $wormCave = $tunnel < 0.052 and $branch < 0.19 and $detail < 0.42;
        $largeChamber = $chamber > 0.30 and $branch < 0.36;

        return $wormCave or $largeChamber;
    }

    /**
     * Samples the complete 3D density field in absolute world coordinates.
     * Positive values are solid rock; negative values are open volume.
     */
    private function getDensity($x, $y, $z, array $climate = null){
        if($climate === null){
            $climate = $this->getClimateSample($x, $z);
        }

        $sampleX = $climate["sampleX"];
        $sampleZ = $climate["sampleZ"];
        // Climate spline values are cached in the column sample and reused
        // for every Y voxel in this density scan.
        $terrainFactor = $climate["terrainFactor"];
        $terrainJaggedness = $climate["terrainJaggedness"];
        $terrainOffsetBlocks = $climate["terrainOffsetBlocks"];
        // Warp the vertical sampling coordinate using a smooth, low-frequency
        // 3D field. The restrained amplitude avoids detached density bands.
        $warpedY = $y + $this->terrainWarpNoiseY->noise3D(
            $sampleX + 311.0, $y * 0.08, $sampleZ - 227.0, true
        ) * 7.5;
        // Climate fields select broad biomes and modulate volumetric detail;
        // no 2D height envelope is added to the final solid/air boundary.
        // The zero-isosurface is driven by XYZ density fields.
        $mountainMask = $climate["mountainMask"];
        $ridgeShape = $climate["ridgeShape"];

        // Continental mass is sampled as a full XYZ field, not a 2D height offset.
        // The same noise sampled at sea level classifies the broad biome zone;
        // varying Y here makes the actual terrain boundary a 3D isosurface.
        $continentalVolume = $this->continentalVolumeNoise->noise3D(
            $sampleX, $warpedY * 3.0, $sampleZ, true
        ) * 43.0;

        // Mountain cores, branching ridges and weathering are separate 3D
        // fields. Their combined displacement is strong enough to shape the
        // visible surface, but their vertical wavelengths remain broad and
        // continuous to avoid stacked horizontal terraces.
        $mountainCore = $this->mountainVolumeNoise->noise3D(
            $sampleX, $warpedY * 1.8, $sampleZ, true
        ) * (4.0 + $mountainMask * 17.0);
        $ridgeVolume = $this->ridgeVolumeNoise->noise3D(
            $sampleX + 173.0, $warpedY * 2.4, $sampleZ - 97.0, true
        );
        $ridgeProfile = 1.0 - abs($ridgeVolume);
        $ridgeMass = ($ridgeProfile - 0.35) * $ridgeShape * $mountainMask * 18.0;
        $erosionVolume = $this->erosionVolumeNoise->noise3D(
            $sampleX - 61.0, $warpedY * 1.6, $sampleZ + 211.0, true
        ) * (1.5 + max(0.0, $climate["erosion"]) * 3.0);
        $detail = $this->detailNoise->noise3D(
            $sampleX, $warpedY * 0.72, $sampleZ, true
        ) * 3.2;
        $mountainRelief = $this->mountainReliefNoise->noise3D(
            $sampleX, $warpedY * 1.25, $sampleZ, true
        ) * (2.0 + $mountainMask * 11.0);

        $volumetricDisplacement = $continentalVolume
            + $mountainCore
            + $ridgeMass
            + $detail
            + $mountainRelief
            - $erosionVolume;

        // One continuous density equation is used for land and ocean.
        // Ocean/land identity comes from a sea-level slice of the 3D
        // continental field, never from a separate 2D seabed height map.
        $density = (self::WATER_HEIGHT + $terrainOffsetBlocks - $y) * $terrainFactor + $volumetricDisplacement;

        // River channels and lake basins are carved into the same volume,
        // with depth profiles that widen toward their beds and lower banks.
        $riverStrength = $climate["riverStrength"] * self::clamp((100.0 - $y) / 38.0, 0.0, 1.0);
        $riverDepthProfile = self::clamp((75.0 - $y) / 22.0, 0.0, 1.0);
        $density -= $riverStrength * (1.5 + 7.0 * $riverDepthProfile);

        $lakeStrength = $climate["lakeStrength"];
        $lakeDepthProfile = self::clamp((68.0 - $y) / 18.0, 0.0, 1.0);
        $density -= $lakeStrength * (1.5 + 11.0 * $lakeDepthProfile);

        return $density;
    }

    private function isAquiferWaterAt($x, $y, $z){
        $level = 29.0 + $this->aquiferLevelNoise->noise2D($x, $z, true) * 12.0;
        $pressure = $this->aquiferPressureNoise->noise3D($x, $y * 0.14, $z, true);
        $barrier = $this->aquiferBarrierNoise->noise3D($x, $y * 0.22, $z, true);
        $reservoir = $this->undergroundWaterNoise->noise3D($x, $y * 0.34, $z, true);

        $fluidLevel = self::clamp($level + $pressure * 3.5, 8.0, 48.0);
        if($y > $fluidLevel){
            return false;
        }

        // A barrier is a local fluid boundary, not a cave-carving mask.
        if($barrier > 0.42){
            return false;
        }

        // Low pressure and a weak reservoir leave shallow cavities dry.
        $fluidHead = $fluidLevel - $y;
        if($pressure < -0.48 and $fluidHead < 7.0){
            return false;
        }
        if($reservoir < -0.40 and $fluidHead < 11.0){
            return false;
        }

        return true;
    }

    /**
     * Deep cave pockets can contain isolated lava aquifers. The narrow Y band
     * keeps lava away from ordinary caves and preserves the legacy sea-level
     * water model above the deep underground.
     */
    private function isAquiferLavaAt($x, $y, $z){
        if($y < 8 or $y > 12){
            return false;
        }

        $lavaPocket = $this->aquiferLavaNoise->noise3D($x, $y * 0.42, $z, true);
        $pressure = $this->aquiferPressureNoise->noise3D($x + 47.0, $y * 0.18, $z - 29.0, true);
        $barrier = $this->aquiferBarrierNoise->noise3D($x, $y * 0.22, $z, true);

        return $lavaPocket > 0.34 and $pressure > -0.20 and $barrier < 0.30;
    }

    /**
     * Fluids are only placed in terrain openings, ocean basins, river channels,
     * lake basins and cave cells explicitly carved from solid rock.
     */
    private function isWaterAt($x, $y, $z, array $climate = null, $carvedCave = false){
        if($carvedCave and $this->isGenerationOptionEnabled("caves", false)
            and $y >= 8 and $y <= 52 and $this->isAquiferWaterAt($x, $y, $z)){
            return true;
        }

        if($y > self::WATER_HEIGHT){
            return false;
        }

        if($climate === null){
            $climate = $this->getClimateSample($x, $z);
        }

        $sampleX = $climate["sampleX"];
        $sampleZ = $climate["sampleZ"];

        if($climate["continentalness"] < -0.025){
            return true;
        }

        if($y <= 59 and $climate["riverStrength"] > 0.58){
            return true;
        }

        if($y <= 60 and $climate["lakeStrength"] > 0.68){
            return true;
        }

        return false;
    }

    /**
     * Biome selection consumes the same climate sample used by the terrain,
     * water and surface systems. Terrain geometry itself remains volumetric.
     */
    private function getBiomeAt($worldX, $worldZ, array $climate = null){
        if($climate === null){
            $climate = $this->getClimateSample($worldX, $worldZ);
        }

        $temperature = $climate["temperature"];
        $rainfall = $climate["humidity"];
        $continent = $climate["continentalness"];
        $mountain = $climate["peaks"];
        $riverStrength = $climate["riverStrength"];
        $variant = $climate["biomeVariant"];

        if($continent < -0.48){
            $biomeId = $temperature < 0.22 ? Biome::FROZEN_OCEAN : Biome::DEEP_OCEAN;
        }elseif($continent < -0.025){
            $biomeId = $temperature < 0.22 ? Biome::FROZEN_OCEAN : Biome::OCEAN;
        }elseif($continent < 0.085){
            if($mountain > 0.22){
                $biomeId = Biome::STONE_BEACH;
            }elseif($temperature < 0.28){
                $biomeId = Biome::COLD_BEACH;
            }else{
                $biomeId = Biome::BEACH;
            }
        }elseif($riverStrength > 0.86){
            $biomeId = $temperature < 0.20 ? Biome::FROZEN_RIVER : Biome::RIVER;
        }elseif($continent > 0.14 and $temperature > 0.65 and $rainfall > 0.82
            and $mountain < 0.12 and $variant > 0.74){
            $biomeId = $variant > 0.84 ? Biome::MUSHROOM_ISLAND : Biome::MUSHROOM_SHORE;
        }elseif($temperature > 0.82 and $rainfall < 0.15){
            $biomeId = $mountain > 0.35 ? Biome::MESA_PLATEAU_F
                : ($mountain > 0.20 ? Biome::MESA_PLATEAU : Biome::MESA);
        }elseif($temperature > 0.76 and $rainfall < 0.27){
            $biomeId = $mountain > 0.20 ? Biome::DESERT_HILLS : Biome::DESERT;
        }elseif($temperature > 0.72 and $rainfall < 0.46){
            $biomeId = $mountain > 0.20 ? Biome::SAVANNA_PLATEAU : Biome::SAVANNA;
        }elseif($temperature > 0.70 and $rainfall > 0.74){
            $biomeId = $rainfall < 0.84 ? Biome::JUNGLE_EDGE
                : ($mountain > 0.20 ? Biome::JUNGLE_HILLS : Biome::JUNGLE);
        }elseif($temperature > 0.48 and $temperature < 0.84 and $rainfall > 0.84 and $mountain < 0.05){
            $biomeId = Biome::SWAMP;
        }elseif($temperature < 0.20){
            $biomeId = $mountain > 0.18 ? Biome::ICE_MOUNTAINS : Biome::ICE_PLAINS;
        }elseif($temperature < 0.42 and $rainfall > 0.48){
            if($temperature < 0.34){
                $biomeId = $mountain > 0.18 ? Biome::COLD_TAIGA_HILLS : Biome::COLD_TAIGA;
            }else{
                $biomeId = $variant > 0.35
                    ? ($mountain > 0.18 ? Biome::MEGA_TAIGA_HILLS : Biome::MEGA_TAIGA)
                    : ($mountain > 0.18 ? Biome::TAIGA_HILLS : Biome::TAIGA);
            }
        }elseif($mountain > 0.55){
            $biomeId = Biome::EXTREME_HILLS_PLUS;
        }elseif($mountain > 0.25){
            $biomeId = Biome::MOUNTAINS;
        }elseif($mountain > 0.16){
            $biomeId = Biome::EXTREME_HILLS_EDGE;
        }elseif($rainfall > 0.82 and $temperature > 0.35 and $temperature < 0.72){
            $biomeId = $variant > 0.42 ? Biome::BIRCH_FOREST_HILLS : Biome::BIRCH_FOREST;
        }elseif($rainfall > 0.68){
            $biomeId = ($temperature > 0.42 and $temperature < 0.78 and $variant > 0.25)
                ? Biome::ROOFED_FOREST
                : ($mountain > 0.16 ? Biome::FOREST_HILLS : Biome::FOREST);
        }else{
            $biomeId = Biome::PLAINS;
        }

        return Biome::getBiome($biomeId);
    }

    /**
     * Finds the first exterior air boundary above the bedrock-connected
     * terrain body. Density remains three-dimensional inside the body (caves
     * and geology are still volumetric), but an isolated upper density band
     * cannot become a floating island or a false surface sample.
     */
    private function getTerrainSurfaceHeight($worldX, $worldZ){
        $climate = $this->getClimateSample($worldX, $worldZ);
        $topSolidY = 0;
        for($y = 1; $y <= 127; ++$y){
            if($this->getDensity($worldX, $y, $worldZ, $climate) > 0.0){
                $topSolidY = $y;
            }elseif($topSolidY > 0 or $y === 1){
                break;
            }
        }

        return $topSolidY;
    }

    /**
     * Applies local surface rules after biome ground cover. Cardinal slope
     * samples cross chunk edges in absolute coordinates so the result is
     * deterministic and does not develop artificial chunk-border seams.
     */
    private function applySurfaceRules($chunk, $chunkX, $chunkZ, array $climateSamples, array $surfaceHeights){
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;
        $externalHeights = [];

        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $surfaceY = $surfaceHeights[$x][$z];
                if($surfaceY <= 0){
                    continue;
                }

                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $slope = 0;
                $neighbors = [
                    [$x - 1, $z, $worldX - 1, $worldZ],
                    [$x + 1, $z, $worldX + 1, $worldZ],
                    [$x, $z - 1, $worldX, $worldZ - 1],
                    [$x, $z + 1, $worldX, $worldZ + 1]
                ];

                foreach($neighbors as $neighbor){
                    $localX = $neighbor[0];
                    $localZ = $neighbor[1];
                    if($localX >= 0 and $localX < 16 and $localZ >= 0 and $localZ < 16){
                        $neighborY = $surfaceHeights[$localX][$localZ];
                    }else{
                        $key = $neighbor[2] . ":" . $neighbor[3];
                        if(!isset($externalHeights[$key])){
                            $externalHeights[$key] = $this->getTerrainSurfaceHeight($neighbor[2], $neighbor[3]);
                        }
                        $neighborY = $externalHeights[$key];
                    }

                    $slope = max($slope, abs($surfaceY - $neighborY));
                }

                $biomeId = $chunk->getBiomeId($x, $z);
                $climate = $climateSamples[$x][$z];

                if($biomeId === Biome::BEACH or $biomeId === Biome::COLD_BEACH){
                    $surfaceBlock = ($slope >= 4 or ($biomeId === Biome::COLD_BEACH and $climate["humidity"] < 0.35))
                        ? Block::GRAVEL
                        : Block::SAND;
                    $chunk->setBlockId($x, $surfaceY, $z, $surfaceBlock);
                    continue;
                }

                if($biomeId === Biome::STONE_BEACH){
                    $chunk->setBlockId($x, $surfaceY, $z, $slope >= 3 ? Block::STONE : Block::GRAVEL);
                    continue;
                }

                $isMesa = $biomeId === Biome::MESA
                    or $biomeId === Biome::MESA_PLATEAU
                    or $biomeId === Biome::MESA_PLATEAU_F;
                $isDesert = $biomeId === Biome::DESERT or $biomeId === Biome::DESERT_HILLS;

                // Expose bedrock where steep, high terrain would not retain
                // a stable soil mantle. Arid sedimentary biomes keep their
                // own sand/clay surface profiles.
                if(!$isMesa and !$isDesert and $slope >= 6 and $surfaceY >= 74){
                    $chunk->setBlockId($x, $surfaceY, $z, Block::STONE);
                    if($slope >= 9 and $surfaceY > 2){
                        $belowId = $chunk->getBlockId($x, $surfaceY - 1, $z);
                        if($belowId === Block::DIRT or $belowId === Block::GRASS){
                            $chunk->setBlockId($x, $surfaceY - 1, $z, Block::STONE);
                        }
                    }
                }
            }
        }
    }

    public function generateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x3d71a9b5 ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;
        $generateCaves = $this->isGenerationOptionEnabled("caves", false);

        $climateSamples = [];
        $surfaceHeights = [];
        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $climate = $this->getClimateSample($worldX, $worldZ);
                $climateSamples[$x][$z] = $climate;
                $biome = $this->getBiomeAt($worldX, $worldZ, $climate);

                $chunk->setBiomeId($x, $z, $biome->getId());
                $color = $biome->getColor();
                $chunk->setBiomeColor($x, $z, ($color >> 16) & 0xff, ($color >> 8) & 0xff, $color & 0xff);
                $chunk->setBlockId($x, 0, $z, Block::BEDROCK);
                $topSolidY = 0;
                $surfaceAirStarted = false;
                $rockMeta = Stone::NORMAL;

                for($y = 1; $y <= 127; ++$y){
                    $densitySolid = false;
                    if(!$surfaceAirStarted){
                        $densitySolid = $this->getDensity($worldX, $y, $worldZ, $climate) > 0.0;
                        if($densitySolid){
                            $topSolidY = $y;
                        }elseif($topSolidY > 0 or $y === 1){
                            // The first exterior air sample ends the connected
                            // surface body. Do not evaluate expensive 3D noise
                            // above it; water below sea level is still filled.
                            $surfaceAirStarted = true;
                        }
                    }

                    $solid = $densitySolid and !$surfaceAirStarted;
                    $carvedCave = false;
                    if($solid and $generateCaves and $y > 7 and $y < 121){
                        if($this->isCaveAt($worldX, $y, $worldZ)){
                            $solid = false;
                            $carvedCave = true;
                        }
                    }

                    if($solid){
                        // The geological bands are low-frequency in Y. A
                        // four-block vertical sampling interval preserves the
                        // 3D strata while avoiding two noise calls per block.
                        if(($y & 3) === 1){
                            $rockMeta = $this->getRockMeta($worldX, $y, $worldZ);
                        }
                        if($rockMeta === Stone::NORMAL){
                            $chunk->setBlockId($x, $y, $z, Block::STONE);
                        }else{
                            $chunk->setBlock($x, $y, $z, Block::STONE, $rockMeta);
                        }
                    }elseif($carvedCave and $generateCaves and $this->isAquiferLavaAt($worldX, $y, $worldZ)){
                        $chunk->setBlockId($x, $y, $z, Block::STILL_LAVA);
                    }elseif($y <= self::WATER_HEIGHT and $this->isWaterAt($worldX, $y, $worldZ, $climate, $carvedCave)){
                        $chunk->setBlockId($x, $y, $z, Block::STILL_WATER);
                    }
                }

                $surfaceHeights[$x][$z] = $topSolidY;
            }
        }

        $this->groundCover->populate($this->level, $chunkX, $chunkZ, $this->random);
        $this->applySurfaceRules($chunk, $chunkX, $chunkZ, $climateSamples, $surfaceHeights);

        // Add a climate- and elevation-dependent snow line using vanilla blocks.
        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                $climate = $climateSamples[$x][$z];
                $temperature = $climate["temperature"];
                if($temperature > 0.38 or $climate["humidity"] < 0.25){
                    continue;
                }
                $snowLine = (int) floor(68.0 + $temperature * 64.0);

                for($y = 126; $y > 1; --$y){
                    $topId = $chunk->getBlockId($x, $y, $z);
                    if($topId === Block::AIR or Block::get($topId)->isTransparent()){
                        continue;
                    }
                    if($y >= $snowLine and $chunk->getBlockId($x, $y + 1, $z) === Block::AIR){
                        $chunk->setBlockId($x, $y + 1, $z, Block::SNOW_LAYER);
                    }
                    break;
                }
            }
        }
    }

    /**
     * Finds the visible support block for one column after terrain and ground
     * cover generation. Leaves and snow layers are transparent to the scan;
     * fluids are returned as a non-plantable surface.
     *
     * @return int[] [y, blockId]
     */
    private function getColumnSurface($chunk, $x, $z){
        for($y = 126; $y > 0; --$y){
            $id = $chunk->getBlockId($x, $y, $z);
            if($id === Block::AIR or $id === Block::LEAVES or $id === Block::LEAVES2 or $id === Block::SNOW_LAYER){
                continue;
            }

            return [$y, $id];
        }

        return [0, Block::BEDROCK];
    }

    /**
     * Returns the vanilla tree species appropriate for a column's biome.
     * Species are restricted to saplings and tree types supported by PE 0.14.
     *
     * @return int|null
     */
    private function getBiomeTreeType($biomeId){
        switch($biomeId){
            case Biome::FOREST:
            case Biome::FOREST_HILLS:
            case Biome::ROOFED_FOREST:
            case Biome::EXTREME_HILLS_EDGE:
            case Biome::EXTREME_HILLS_PLUS:
            case Biome::SWAMP:
            case Biome::SAVANNA:
            case Biome::SAVANNA_PLATEAU:
            case Biome::PLAINS:
                return Sapling::OAK;

            case Biome::BIRCH_FOREST:
            case Biome::BIRCH_FOREST_HILLS:
                return Sapling::BIRCH;

            case Biome::TAIGA:
            case Biome::TAIGA_HILLS:
            case Biome::COLD_TAIGA:
            case Biome::COLD_TAIGA_HILLS:
            case Biome::MEGA_TAIGA:
            case Biome::MEGA_TAIGA_HILLS:
                return Sapling::SPRUCE;

            case Biome::JUNGLE:
            case Biome::JUNGLE_HILLS:
            case Biome::JUNGLE_EDGE:
                return Sapling::JUNGLE;
        }

        return null;
    }

    /**
     * Places trees using the biome assigned to each individual column rather
     * than the dominant biome for the whole chunk. Tree roots stay far enough
     * from chunk edges to keep their vanilla canopy inside the owning chunk.
     */
    private function populateBiomeTrees($chunk, $chunkX, $chunkZ){
        if(!$this->isGenerationOptionEnabled("trees", true)){
            return;
        }

        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;

        // PopulationTask locks a 3x3 chunk neighborhood, so tree canopies
        // may safely cross into adjacent generated chunks without racing a
        // neighboring population worker. Keep only a one-block root margin.
        for($x = 1; $x <= 14; ++$x){
            for($z = 1; $z <= 14; ++$z){
                $biomeId = $chunk->getBiomeId($x, $z);
                $treeType = $this->getBiomeTreeType($biomeId);
                if($treeType === null){
                    continue;
                }

                $treeChance = 0;
                switch($biomeId){
                    case Biome::TAIGA:
                    case Biome::TAIGA_HILLS:
                    case Biome::COLD_TAIGA:
                    case Biome::COLD_TAIGA_HILLS:
                    case Biome::MEGA_TAIGA:
                    case Biome::MEGA_TAIGA_HILLS:
                        $treeChance = 82;
                        break;
                    case Biome::FOREST:
                    case Biome::FOREST_HILLS:
                    case Biome::ROOFED_FOREST:
                    case Biome::EXTREME_HILLS_EDGE:
                    case Biome::EXTREME_HILLS_PLUS:
                    case Biome::BIRCH_FOREST:
                    case Biome::BIRCH_FOREST_HILLS:
                        $treeChance = 48;
                        break;
                    case Biome::JUNGLE:
                    case Biome::JUNGLE_HILLS:
                    case Biome::JUNGLE_EDGE:
                        $treeChance = 34;
                        break;
                    case Biome::SWAMP:
                        $treeChance = 20;
                        break;
                    case Biome::SAVANNA:
                    case Biome::SAVANNA_PLATEAU:
                        $treeChance = 12;
                        break;
                    case Biome::PLAINS:
                        $treeChance = 5;
                        break;
                }

                if($treeChance <= 0 or $this->random->nextBoundedInt(1000) >= $treeChance){
                    continue;
                }

                $surface = $this->getColumnSurface($chunk, $x, $z);
                $surfaceY = $surface[0];
                $surfaceId = $surface[1];
                if($surfaceY < 1 or $surfaceY > 114 or !in_array($surfaceId, [Block::GRASS, Block::DIRT, Block::PODZOL], true)){
                    continue;
                }

                $worldX = $baseX + $x;
                $worldZ = $baseZ + $z;
                ObjectTree::growTree(
                    $this->level,
                    $worldX,
                    $surfaceY + 1,
                    $worldZ,
                    $this->random,
                    $treeType
                );
            }
        }
    }

    /**
     * Places small surface features by per-column biome. This prevents a
     * forest or plains majority vote from painting vegetation across adjacent
     * desert, taiga, swamp and jungle columns.
     */
    private function populateBiomePlants($chunk, $chunkX, $chunkZ){
        $baseX = $chunkX << 4;
        $baseZ = $chunkZ << 4;

        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $biomeId = $chunk->getBiomeId($x, $z);
                $surface = $this->getColumnSurface($chunk, $x, $z);
                $surfaceY = $surface[0];
                $surfaceId = $surface[1];
                $plantY = $surfaceY + 1;

                if($surfaceY < 1 or $plantY > 126 or $chunk->getBlockId($x, $plantY, $z) !== Block::AIR){
                    continue;
                }

                if($biomeId === Biome::MUSHROOM_ISLAND and $surfaceId === Block::MYCELIUM){
                    if($this->random->nextBoundedInt(100) < 9){
                        $mushroom = $this->random->nextBoundedInt(2) === 0
                            ? Block::BROWN_MUSHROOM
                            : Block::RED_MUSHROOM;
                        $chunk->setBlockId($x, $plantY, $z, $mushroom);
                    }
                    continue;
                }

                if($biomeId === Biome::DESERT or $biomeId === Biome::DESERT_HILLS){
                    if($surfaceId === Block::SAND and $this->random->nextBoundedInt(100) < 8){
                        $chunk->setBlockId($x, $plantY, $z, Block::DEAD_BUSH);
                    }
                    if($surfaceId === Block::SAND and $x > 0 and $x < 15 and $z > 0 and $z < 15
                        and $chunk->getBlockId($x, $plantY, $z) === Block::AIR
                        and $this->random->nextBoundedInt(1000) < 4){
                        $clear = true;
                        foreach([[-1, 0], [1, 0], [0, -1], [0, 1]] as $direction){
                            if($chunk->getBlockId($x + $direction[0], $plantY, $z + $direction[1]) !== Block::AIR){
                                $clear = false;
                                break;
                            }
                        }
                        if($clear){
                            $height = 1 + $this->random->nextBoundedInt(2);
                            for($offset = 0; $offset < $height and $plantY + $offset <= 126; ++$offset){
                                $chunk->setBlockId($x, $plantY + $offset, $z, Block::CACTUS);
                            }
                        }
                    }
                    continue;
                }

                if($surfaceId !== Block::GRASS and $surfaceId !== Block::PODZOL){
                    continue;
                }

                $grassChance = 0;
                $flowerChance = 0;
                switch($biomeId){
                    case Biome::PLAINS:
                        $grassChance = 11;
                        $flowerChance = 5;
                        break;
                    case Biome::FOREST:
                    case Biome::FOREST_HILLS:
                    case Biome::ROOFED_FOREST:
                        $grassChance = 12;
                        $flowerChance = 2;
                        break;
                    case Biome::BIRCH_FOREST:
                    case Biome::BIRCH_FOREST_HILLS:
                        $grassChance = 10;
                        $flowerChance = 3;
                        break;
                    case Biome::JUNGLE:
                    case Biome::JUNGLE_HILLS:
                    case Biome::JUNGLE_EDGE:
                        $grassChance = 17;
                        $flowerChance = 3;
                        break;
                    case Biome::SAVANNA:
                    case Biome::SAVANNA_PLATEAU:
                        $grassChance = 8;
                        $flowerChance = 1;
                        break;
                    case Biome::TAIGA:
                    case Biome::TAIGA_HILLS:
                    case Biome::COLD_TAIGA:
                    case Biome::COLD_TAIGA_HILLS:
                    case Biome::MEGA_TAIGA:
                    case Biome::MEGA_TAIGA_HILLS:
                        $grassChance = 7;
                        $flowerChance = 1;
                        break;
                    case Biome::SWAMP:
                        $grassChance = 10;
                        $flowerChance = 2;
                        break;
                }

                if($grassChance > 0 and $this->random->nextBoundedInt(100) < $grassChance){
                    $chunk->setBlock($x, $plantY, $z, Block::TALL_GRASS, 1);
                    continue;
                }

                if($flowerChance > 0 and $this->random->nextBoundedInt(100) < $flowerChance){
                    $flowerId = $this->random->nextBoundedInt(3) === 0 ? Block::DANDELION : Block::RED_FLOWER;
                    $chunk->setBlock($x, $plantY, $z, $flowerId, 0);
                }
            }
        }

        // Sugarcane is tied to actual adjacent water, not merely a plains
        // majority biome. Only PE 0.14 reed blocks are written.
        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $biomeId = $chunk->getBiomeId($x, $z);
                if(!in_array($biomeId, [Biome::PLAINS, Biome::SWAMP, Biome::JUNGLE], true)){
                    continue;
                }

                $surface = $this->getColumnSurface($chunk, $x, $z);
                $surfaceY = $surface[0];
                $surfaceId = $surface[1];
                $plantY = $surfaceY + 1;
                if($surfaceY < 1 or $plantY > 125 or $chunk->getBlockId($x, $plantY, $z) !== Block::AIR
                    or !in_array($surfaceId, [Block::GRASS, Block::DIRT, Block::SAND], true)
                    or $this->random->nextBoundedInt(1000) >= 12){
                    continue;
                }

                $adjacentWater = false;
                foreach([[-1, 0], [1, 0], [0, -1], [0, 1]] as $direction){
                    $waterId = $this->level->getBlockIdAt(
                        $baseX + $x + $direction[0],
                        $surfaceY + 1,
                        $baseZ + $z + $direction[1]
                    );
                    if($waterId === Block::WATER or $waterId === Block::STILL_WATER){
                        $adjacentWater = true;
                        break;
                    }
                }

                if($adjacentWater){
                    $chunk->setBlockId($x, $plantY, $z, Block::SUGARCANE_BLOCK);
                }
            }
        }
    }

    /**
     * Rare, biome-gated vanilla structures. The complete footprint must be
     * desert, flat and sandy; templates are kept inside one owner chunk so
     * parallel neighboring population tasks never write the same chunk.
     */
    private function populateBiomeStructures($chunk, $chunkX, $chunkZ){
        if($this->random->nextBoundedInt(128) !== 0){
            return;
        }

        $originX = 5 + $this->random->nextBoundedInt(6);
        $originZ = 5 + $this->random->nextBoundedInt(6);
        $surfaceY = null;

        for($x = $originX; $x < $originX + 5; ++$x){
            for($z = $originZ; $z < $originZ + 5; ++$z){
                $biomeId = $chunk->getBiomeId($x, $z);
                if($biomeId !== Biome::DESERT and $biomeId !== Biome::DESERT_HILLS){
                    return;
                }

                $surface = $this->getColumnSurface($chunk, $x, $z);
                if($surface[1] !== Block::SAND){
                    return;
                }

                if($surfaceY === null){
                    $surfaceY = $surface[0];
                }elseif($surface[0] !== $surfaceY){
                    return;
                }
            }
        }

        if($surfaceY === null or $surfaceY < 64 or $surfaceY > 116){
            return;
        }

        $template = VanillaStructureTemplates::desertWell();
        $template->place(
            $chunk,
            $chunkX,
            $chunkZ,
            ($chunkX << 4) + $originX,
            $surfaceY,
            ($chunkZ << 4) + $originZ,
            $this->random->nextBoundedInt(4)
        );
    }

    /**
     * Low-frequency woodland ruins share the same template engine as desert
     * wells. The 5x5 area must have one flat grassy/forest floor level.
     */
    private function populateForestRuin($chunk, $chunkX, $chunkZ){
        if($this->random->nextBoundedInt(384) !== 0){
            return;
        }

        $originX = 5 + $this->random->nextBoundedInt(6);
        $originZ = 5 + $this->random->nextBoundedInt(6);
        $surfaceY = null;
        $forestBiomes = [
            Biome::FOREST,
            Biome::FOREST_HILLS,
            Biome::BIRCH_FOREST,
            Biome::BIRCH_FOREST_HILLS,
            Biome::TAIGA,
            Biome::TAIGA_HILLS,
            Biome::COLD_TAIGA,
            Biome::COLD_TAIGA_HILLS
        ];

        for($x = $originX; $x < $originX + 5; ++$x){
            for($z = $originZ; $z < $originZ + 5; ++$z){
                if(!in_array($chunk->getBiomeId($x, $z), $forestBiomes, true)){
                    return;
                }

                $surface = $this->getColumnSurface($chunk, $x, $z);
                if(!in_array($surface[1], [Block::GRASS, Block::DIRT, Block::PODZOL], true)){
                    return;
                }

                if($surfaceY === null){
                    $surfaceY = $surface[0];
                }elseif($surface[0] !== $surfaceY){
                    return;
                }
            }
        }

        if($surfaceY === null or $surfaceY < 58 or $surfaceY > 108){
            return;
        }

        VanillaStructureTemplates::mossyRuin()->place(
            $chunk,
            $chunkX,
            $chunkZ,
            ($chunkX << 4) + $originX,
            $surfaceY,
            ($chunkZ << 4) + $originZ,
            $this->random->nextBoundedInt(4)
        );
    }

    public function populateChunk($chunkX, $chunkZ){
        $this->random->setSeed(0x3d71a9b5 ^ ($chunkX << 8) ^ $chunkZ ^ $this->level->getSeed());

        $this->undergroundPopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        if($this->isGenerationOptionEnabled("ores", true)){
            $this->orePopulator->populate($this->level, $chunkX, $chunkZ, $this->random);
        }

        // Select the dominant biome instead of trusting a single center column.
        $chunk = $this->level->getChunk($chunkX, $chunkZ);
        $biomeCounts = [];
        for($x = 0; $x < 16; ++$x){
            for($z = 0; $z < 16; ++$z){
                $biomeId = $chunk->getBiomeId($x, $z);
                if(!isset($biomeCounts[$biomeId])){
                    $biomeCounts[$biomeId] = 0;
                }
                ++$biomeCounts[$biomeId];
            }
        }

        arsort($biomeCounts, SORT_NUMERIC);
        $dominantBiomeId = key($biomeCounts);
        if($dominantBiomeId !== null){
            // Preserve non-surface features from the legacy biome system;
            // column vegetation is generated below from each stored biome ID.
            Biome::getBiome($dominantBiomeId)->populateChunk($this->level, $chunkX, $chunkZ, $this->random, true);
        }

        $this->populateBiomeStructures($chunk, $chunkX, $chunkZ);
        $this->populateForestRuin($chunk, $chunkX, $chunkZ);
        $this->populateBiomeTrees($chunk, $chunkX, $chunkZ);
        $this->populateBiomePlants($chunk, $chunkX, $chunkZ);
    }

    public function getSpawn(){
        $x = 127;
        $z = 127;

        $climate = $this->getClimateSample($x, $z);
        $surfaceY = $this->getTerrainSurfaceHeight($x, $z);
        if($surfaceY > 0 and !$this->isWaterAt($x, $surfaceY + 1, $z, $climate)){
            return new Vector3(127.5, min(125, $surfaceY + 2), 127.5);
        }

        return new Vector3(127.5, self::WATER_HEIGHT + 2, 127.5);
    }
}
