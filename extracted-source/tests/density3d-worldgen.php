<?php
/*
 * Regression checks for TerraCore's deterministic 3D noise and shared
 * climate-driven terrain sampler. Runtime terrain still needs client testing.
 */
$root = dirname(__DIR__);

require_once $root . "/src/pocketmine/utils/Random.php";
require_once $root . "/src/pocketmine/level/generator/noise/Noise.php";
require_once $root . "/src/pocketmine/level/generator/noise/Perlin.php";

use pocketmine\level\generator\noise\Noise;
use pocketmine\level\generator\noise\Perlin;
use pocketmine\utils\Random;

$floorCases = [
    [-257.1, -258],
    [-2.0, -2],
    [-1.01, -2],
    [-1.0, -1],
    [-0.001, -1],
    [0.0, 0],
    [0.999, 0],
    [1.0, 1],
    [256.75, 256]
];

foreach($floorCases as $case){
    $actual = Noise::floor($case[0]);
    if($actual !== $case[1]){
        throw new RuntimeException("Noise floor regression at " . $case[0] . ": expected " . $case[1] . ", got " . $actual);
    }
}

$noiseA = new Perlin(new Random(140314), 4, 0.50, 1 / 128);
$noiseB = new Perlin(new Random(140314), 4, 0.50, 1 / 128);
$noiseA->setOffset(0, 0, 0);
$noiseB->setOffset(0, 0, 0);

$samples = [
    [-2048.25, 12.5, -1024.75],
    [-16.0, 63.0, -0.001],
    [-0.0001, 31.25, 7.75],
    [0.0, 31.25, 7.75],
    [15.9999, 80.0, 16.0001],
    [1024.5, 96.0, 2048.25]
];

foreach($samples as $point){
    $first = $noiseA->noise3D($point[0], $point[1], $point[2], true);
    $second = $noiseB->noise3D($point[0], $point[1], $point[2], true);
    if(!is_finite($first) or $first !== $second){
        throw new RuntimeException("3D noise is not deterministic at " . implode(",", $point));
    }
}

$axisSample = [137.25, 42.5, -91.75];
$base3D = $noiseA->noise3D($axisSample[0], $axisSample[1], $axisSample[2], true);
$vertical3D = $noiseA->noise3D($axisSample[0], $axisSample[1] + 19.0, $axisSample[2], true);
$horizontalX3D = $noiseA->noise3D($axisSample[0] + 19.0, $axisSample[1], $axisSample[2], true);
$horizontalZ3D = $noiseA->noise3D($axisSample[0], $axisSample[1], $axisSample[2] + 19.0, true);
if(abs($base3D - $vertical3D) < 0.000001
    or abs($base3D - $horizontalX3D) < 0.000001
    or abs($base3D - $horizontalZ3D) < 0.000001){
    throw new RuntimeException("3D terrain noise must respond independently to X, Y and Z coordinates");
}

$left = $noiseA->noise3D(-0.000001, 31.25, -4.75, true);
$right = $noiseA->noise3D(0.000001, 31.25, -4.75, true);
if(abs($left - $right) > 0.001){
    throw new RuntimeException("Perlin noise is discontinuous across the zero-coordinate lattice boundary");
}

$densitySource = file_get_contents($root . "/src/pocketmine/level/generator/density3d/Density3D.php");
foreach([
    "private function getClimateSample",
    '"continentalness" => $continentalness',
    '"erosion" => $erosion',
    '"weirdness" => $weirdness',
    '"peaksAndValleys" => $peaksAndValleys',
    '"temperature" => $temperature',
    '"biomeVariant" => $biomeVariant',
    'private $continentalVolumeNoise',
    'private $mountainVolumeNoise',
    'private $ridgeVolumeNoise',
    'private $erosionVolumeNoise',
    'private $terrainWarpNoiseY',
    '$this->continentalVolumeNoise = new Perlin($random, 4, 0.52, 1 / 700)',
    '$this->mountainVolumeNoise = new Perlin($random, 5, 0.52, 1 / 390)',
    '$this->ridgeVolumeNoise = new Perlin($random, 4, 0.50, 1 / 220)',
    '$this->erosionVolumeNoise = new Perlin($random, 3, 0.50, 1 / 115)',
    '$this->terrainWarpNoiseY = new Perlin($random, 3, 0.50, 1 / 520)',
    'const HYDROLOGY_ACCUMULATION_RADIUS = 6',
    'const HYDROLOGY_MAX_FLOW_STEPS = 32',
    'Biome::MUSHROOM_ISLAND',
    'Biome::ROOFED_FOREST',
    'Biome::MEGA_TAIGA',
    'Biome::EXTREME_HILLS_PLUS',
    '"humidity" => $humidity',
    '$climate["continentalness"]',
    '$this->continentalVolumeNoise->noise3D(',
    'private function getDensity',
    '$climate["peaksAndValleys"]',
    '"lakeStrength" => $lakeStrength',
    '$climate["lakeStrength"]',
    '$this->getLakeStrength($sampleX, $sampleZ)',
    '$climateSamples[$x][$z]',
    '$this->getDensity($worldX, $y, $worldZ, $climate)',
    '$surfaceAirStarted',
    '$this->continentalVolumeNoise->noise3D(',
    '$density = (self::WATER_HEIGHT + $terrainOffsetBlocks - $y) * $terrainFactor',
    '$this->isWaterAt($worldX, $y, $worldZ, $climate, $carvedCave)',
    "private function getTerrainSurfaceHeight",
    "private function applySurfaceRules",
    '$this->getTerrainSurfaceHeight($neighbor[2], $neighbor[3])',
    '$this->applySurfaceRules($chunk, $chunkX, $chunkZ, $climateSamples, $surfaceHeights)',
    '$surfaceHeights[$x][$z] = $topSolidY',
    '$snowLine = (int) floor(68.0 + $temperature * 64.0)',
    '$climate["humidity"] < 0.25',
    'Biome::BEACH',
    'Block::GRAVEL',
    'Block::STONE',
    'const HYDROLOGY_CELL_SIZE = 8',
    'private function getHydrologyBaseHeight',
    '$this->getDensity($worldX, $sampleY, $worldZ, $climate)',
    'for($sampleY = 1; $sampleY <= 127; $sampleY += 4)',
    'for($refineY = $lastSolidY + 1; $refineY <= 127; ++$refineY)',
    'Biome::MUSHROOM_SHORE',
    'Block::BROWN_MUSHROOM',
    'Block::RED_MUSHROOM',
    'private function getHydrologyFlowDirection',
    'private function getHydrologyAccumulation',
    'private function getRiverHorizontalStrength',
    '$isRiverMouth = $startHeight > self::WATER_HEIGHT and $endHeight < self::WATER_HEIGHT',
    'if($isRiverMouth and $accumulation >= 8.0)',
    '$perpendicularX = -$direction[1]',
    '$branchWidth = max(0.75, $width * 0.28)',
    '$branchFalloff * $flowFactor * 0.72',
    'floor($x / self::HYDROLOGY_CELL_SIZE)',
    'floor($z / self::HYDROLOGY_CELL_SIZE)',
    '$this->getRiverStrength($worldX, self::WATER_HEIGHT, $worldZ)',
    'private function getCachedRiverHorizontalStrength',
    'const RIVER_SAMPLE_SPACING = 4',
    '$this->getCachedRiverHorizontalStrength($x, $z)',
    'private $mountainReliefNoise',
    '$this->mountainReliefNoise = new Perlin($random, 4, 0.50, 1 / 155)',
    '$mountainPotential = $climate["peaks"] * 0.76',
    '$ridgeShape = pow(',
    '$volumetricDisplacement = $continentalVolume',
    '$ridgeProfile = 1.0 - abs($ridgeVolume)',
    '+ $mountainRelief',
    '$density -= $riverStrength * (1.5 + 7.0 * $riverDepthProfile)',
    '$climate["riverStrength"] > 0.58',
    '$climate["riverStrength"] * self::clamp((100.0 - $y) / 38.0, 0.0, 1.0)'
] as $required){
    if(strpos($densitySource, $required) === false){
        throw new RuntimeException("Shared climate / 3D density integration is missing: " . $required);
    }
}

$caveMethodStart = strpos($densitySource, "private function isCaveAt");
$caveMethodEnd = strpos($densitySource, "private function getDensity", $caveMethodStart);
$caveMethod = substr($densitySource, $caveMethodStart, $caveMethodEnd - $caveMethodStart);
if(substr_count($caveMethod, "->noise3D(") !== 4){
    throw new RuntimeException("Cave generation must not evaluate more than four 3D noise fields per solid voxel");
}

$densityMethodStart = strpos($densitySource, "private function getDensity");
$densityMethodEnd = strpos($densitySource, "private function isAquiferWaterAt", $densityMethodStart);
$densityMethod = substr($densitySource, $densityMethodStart, $densityMethodEnd - $densityMethodStart);
if(strpos($densityMethod, "powerNukkitXClimateSpline->") !== false
    or strpos($densityMethod, "powerNukkitXOffsetSpline->") !== false
    or strpos($densityMethod, "DensityRidgesFolded::apply") !== false){
    throw new RuntimeException("Climate-only spline evaluation must be cached outside the per-voxel density method");
}
$climateMethodStart = strpos($densitySource, "private function getClimateSample");
$climateMethodEnd = strpos($densitySource, "private function getRockMeta", $climateMethodStart);
$climateMethod = substr($densitySource, $climateMethodStart, $climateMethodEnd - $climateMethodStart);
foreach([
    "private function addTerrainSplineFields",
    "return $this->addTerrainSplineFields($climate)",
    '$climate["terrainFactor"] = $terrainFactor',
    '$climate["terrainJaggedness"] = $terrainJaggedness',
    '$climate["terrainOffsetBlocks"] =',
    '$climate["mountainMask"] = $mountainMask',
    '$climate["ridgeShape"] = $ridgeShape'
] as $cachedField){
    if(strpos($climateMethod, $cachedField) === false){
        throw new RuntimeException("Per-column climate spline cache is missing: " . $cachedField);
    }
}
if(substr_count($densityMethod, "->noise3D(") !== 7){
    throw new RuntimeException("Terrain density must sample six volumetric landform fields plus one vertical domain-warp field per voxel");
}
if(strpos($densityMethod, "->noise2D(") !== false){
    throw new RuntimeException("Terrain geometry must not use a 2D noise height-map sample");
}
if(strpos($densityMethod, '$this->mountainReliefNoise->noise3D(') === false
    or strpos($densityMethod, '$warpedY * 1.25') === false
    or strpos($densityMethod, '$sampleZ, true') === false
    or strpos($densityMethod, '$mountainRelief =') === false){
    throw new RuntimeException("Mountain relief must be sampled in all three world axes");
}

if(strpos($densityMethod, '$warpedY = $y + $this->terrainWarpNoiseY->noise3D(') === false
    or strpos($densityMethod, ') * 7.5;') === false){
    throw new RuntimeException("3D terrain density must include restrained vertical domain warping");
}

foreach(['$warpedY * 3.0', '$warpedY * 1.8', '$warpedY * 2.4', '$warpedY * 1.6', '$warpedY * 0.72', '$warpedY * 1.25', '$volumetricDisplacement'] as $volumeTerm){
    if(strpos($densityMethod, $volumeTerm) === false){
        throw new RuntimeException("The volumetric density field is missing XYZ term: " . $volumeTerm);
    }
}

$generationStart = strpos($densitySource, "public function generateChunk(");
$generationEnd = strpos($densitySource, "private function getColumnSurface", $generationStart);
$generationMethod = substr($densitySource, $generationStart, $generationEnd - $generationStart);
if(strpos($generationMethod, 'if(($y & 3) === 1)') === false
    or strpos($generationMethod, 'elseif($y <= self::WATER_HEIGHT and $this->isWaterAt') === false){
    throw new RuntimeException("Generation must cache low-frequency rock strata and retain below-sea-level water fill");
}

$riverMethodStart = strpos($densitySource, "private function getRiverStrength");
$riverMethodEnd = strpos($densitySource, "private function getLakeStrength", $riverMethodStart);
$riverMethod = substr($densitySource, $riverMethodStart, $riverMethodEnd - $riverMethodStart);
if(strpos($riverMethod, '$this->riverNoise') !== false or strpos($riverMethod, '$this->riverBranchNoise') !== false){
    throw new RuntimeException("River strength still depends on decorative Perlin channel fields");
}

foreach([
    'private function getColumnSurface',
    'private function getBiomeTreeType',
    'private function populateBiomeTrees',
    'private function populateBiomePlants',
    '$chunk->getBiomeId($x, $z)',
    'Biome::getBiome($dominantBiomeId)->populateChunk($this->level, $chunkX, $chunkZ, $this->random, true)',
    'ObjectTree::growTree(',
    'Sapling::SPRUCE',
    'Sapling::BIRCH',
    'Sapling::JUNGLE',
    'Block::TALL_GRASS',
    'Block::DEAD_BUSH',
    'Block::CACTUS',
    'Block::SUGARCANE_BLOCK',
    '$baseX + $x + $direction[0]'
] as $required){
    if(strpos($densitySource, $required) === false){
        throw new RuntimeException("Per-column biome population is missing: " . $required);
    }
}

$serverSource = file_get_contents($root . "/src/pocketmine/Server.php");
if(strpos($serverSource, '$poolSize = max(1, $processors - 1)') === false){
    throw new RuntimeException("Automatic async worker sizing must reserve at most one CPU core");
}

$levelSource = file_get_contents($root . "/src/pocketmine/level/Level.php");
$populationMethodStart = strpos($levelSource, "public function populateChunk(");
$populationMethodEnd = strpos($levelSource, "public function generateChunk(", $populationMethodStart);
$populationMethod = substr($levelSource, $populationMethodStart, $populationMethodEnd - $populationMethodStart);
if(strpos($populationMethod, '$xx = -1; $xx <= 1; ++$xx') === false
    or strpos($populationMethod, '$zz = -1; $zz <= 1; ++$zz') === false
    or strpos($populationMethod, '$this->chunkPopulationLock[Level::chunkHash($x + $xx, $z + $zz)] = true') === false){
    throw new RuntimeException("PopulationTask does not lock the full 3x3 chunk neighborhood");
}
if(strpos($densitySource, 'for($x = 1; $x <= 14; ++$x)') === false
    or strpos($densitySource, 'for($z = 1; $z <= 14; ++$z)') === false){
    throw new RuntimeException("Biome trees still use a wide artificial chunk-border margin");
}

$managerSource = file_get_contents($root . "/src/pocketmine/level/SimpleChunkManager.php");
$registerTaskSource = file_get_contents($root . "/src/pocketmine/level/generator/GeneratorRegisterTask.php");
$biomeSource = file_get_contents($root . "/src/pocketmine/level/generator/biome/Biome.php");
foreach([
    'public function populateChunk(ChunkManager $level, $chunkX, $chunkZ, Random $random, $skipSurfaceFeatures = false)',
    'if($skipSurfaceFeatures and in_array(get_class($populator), $surfaceFeatureClasses, true))',
    'Tree::class',
    'Flower::class',
    'TallGrass',
    'Cactus'
] as $required){
    if(strpos($biomeSource, $required) === false){
        throw new RuntimeException("Biome surface-feature filtering is missing: " . $required);
    }
}


if(strpos($registerTaskSource, 'public $generationOptions') !== false){
    throw new RuntimeException("AsyncTask must not store generation options in a shared array property");
}

foreach([
    [$managerSource, "public function isGenerationOptionEnabled", "Worker chunk manager has no generation-option accessor"],
    [$managerSource, 'foreach(["caves", "ores", "trees"] as $option)', "Worker chunk manager does not whitelist generation toggles"],
    [$registerTaskSource, '$this->generateCaves = (bool) $server->generateCavesEnabled', "Cave toggle is not captured as an AsyncTask scalar"],
    [$registerTaskSource, '$this->generateOres = (bool) $server->generateOresEnabled', "Ore toggle is not captured as an AsyncTask scalar"],
    [$registerTaskSource, '$this->generateTrees = (bool) $server->generateTreesEnabled', "Tree toggle is not captured as an AsyncTask scalar"],
    [$registerTaskSource, '$generationOptions = [', "Worker generation options are not reconstructed locally"],
    [$registerTaskSource, '"caves" => (bool) $this->generateCaves', "Worker cave option is not reconstructed from its scalar property"],
    [$registerTaskSource, '"ores" => (bool) $this->generateOres', "Worker ore option is not reconstructed from its scalar property"],
    [$registerTaskSource, '"trees" => (bool) $this->generateTrees', "Worker tree option is not reconstructed from its scalar property"],
    [$registerTaskSource, 'new SimpleChunkManager($this->seed, $this->waterHeight, $generationOptions)', "Generation options are not passed as a worker-local array"],
    [$biomeSource, 'elseif($level instanceof SimpleChunkManager)', "Biome populators do not honor worker tree settings"],
    [$densitySource, 'isGenerationOptionEnabled("caves", false)', "Density3D cave generation does not read worker options"],
    [$densitySource, 'isGenerationOptionEnabled("ores", true)', "Density3D ore generation does not read worker options"],
    [$densitySource, "private function isAquiferWaterAt", "Local aquifer sampler is missing"],
    [$densitySource, 'private $aquiferLavaNoise', "Deep lava aquifer noise field is missing"],
    [$densitySource, "private function isAquiferLavaAt", "Deep lava aquifer sampler is missing"],
    [$densitySource, 'Block::STILL_LAVA', "Carved deep cave pockets do not place still lava"],
    [$densitySource, '$this->aquiferLavaNoise = new Perlin($random, 3, 0.50, 1 / 96)', "Lava aquifer noise is not independently seeded"],
    [$densitySource, 'if($y < 8 or $y > 12)', "Lava aquifers are not restricted to the deep cave band"],
    [$densitySource, 'private $aquiferLevelNoise', "Aquifer level field is missing"],
    [$densitySource, 'private $aquiferBarrierNoise', "Aquifer barrier field is missing"],
    [$densitySource, 'private $aquiferPressureNoise', "Aquifer pressure field is missing"],
    [$densitySource, 'if($carvedCave and $this->isGenerationOptionEnabled("caves", false)', "Aquifer can fill cells which were not carved as caves"],
    [$densitySource, 'if($barrier > 0.42)', "Aquifer fluid barriers are not enforced"],
    [$densitySource, 'if($y > $fluidLevel)', "Aquifer local fluid level is not enforced"],
    [$densitySource, '$carvedCave = true', "Carved cave state is not passed into fluid placement"],
    [$densitySource, '$this->isWaterAt($worldX, $y, $worldZ, $climate, $carvedCave)', "Cave carving state is not passed to aquifer placement"]
] as $check){
    if(strpos($check[0], $check[1]) === false){
        throw new RuntimeException($check[2]);
    }
}

if(strpos($densitySource, '$continentalMass = $continent * 43.0') !== false
    or strpos($densitySource, '$oceanFloorHeight') !== false
    or strpos($densitySource, '$mountainMask * $ridgeShape * 36.0') !== false){
    throw new RuntimeException("Terrain geometry still contains a direct 2D continental, ocean or mountain height envelope");
}

if(strpos($densitySource, '$this->continentNoise->noise2D($sampleX, $sampleZ, true)') !== false){
    throw new RuntimeException("Biome continentalness must be sampled from the shared 3D continental field");
}

echo "Density3D climate, volumetric continents, D8 hydrology, aquifer and async-option regression checks passed" . PHP_EOL;
