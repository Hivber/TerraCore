<?php
/*
 * Regression tests for validated, rotatable, chunk-bounded structure templates.
 */

require_once dirname(__DIR__) . "/src/pocketmine/level/generator/structure/StructureTemplate.php";
require_once dirname(__DIR__) . "/src/pocketmine/level/generator/structure/VanillaStructureTemplates.php";

use pocketmine\level\generator\structure\StructureTemplate;
use pocketmine\level\generator\structure\VanillaStructureTemplates;

$template = new StructureTemplate(5, 5, 5, [
    [0, 0, 0, 24, 0],
    [2, 1, 2, 9, 0],
    [4, 4, 4, 24, 0]
]);
if($template->getSizeX() !== 5 or $template->getSizeY() !== 5
    or $template->getSizeZ() !== 5 or $template->getBlockCount() !== 3){
    throw new RuntimeException("Structure template dimensions or block count changed unexpectedly");
}

for($rotation = 0; $rotation < 4; ++$rotation){
    $occupied = [];
    for($x = 0; $x < 5; ++$x){
        for($z = 0; $z < 5; ++$z){
            $point = StructureTemplate::transformPosition($x, $z, 5, 5, $rotation);
            if($point[0] < 0 or $point[0] > 4 or $point[1] < 0 or $point[1] > 4){
                throw new RuntimeException("Rotated structure coordinate escaped its footprint");
            }
            $key = $point[0] . ":" . $point[1];
            if(isset($occupied[$key])){
                throw new RuntimeException("Structure rotation produced overlapping horizontal coordinates");
            }
            $occupied[$key] = true;
        }
    }
    if(count($occupied) !== 25){
        throw new RuntimeException("Structure rotation lost footprint coordinates");
    }
}

$invalidRejected = false;
try{
    new StructureTemplate(5, 5, 5, [[5, 0, 0, 24, 0]]);
}catch(InvalidArgumentException $e){
    $invalidRejected = true;
}
if(!$invalidRejected){
    throw new RuntimeException("Out-of-bounds template blocks were accepted");
}

$duplicateRejected = false;
try{
    new StructureTemplate(1, 1, 1, [[0, 0, 0, 1, 0], [0, 0, 0, 2, 0]]);
}catch(InvalidArgumentException $e){
    $duplicateRejected = true;
}
if(!$duplicateRejected){
    throw new RuntimeException("Duplicate template coordinates were accepted");
}

$root = dirname(__DIR__);
$templateSource = file_get_contents($root . "/src/pocketmine/level/generator/structure/StructureTemplate.php");
$vanillaTemplateSource = file_get_contents($root . "/src/pocketmine/level/generator/structure/VanillaStructureTemplates.php");
foreach(["Block::SANDSTONE", "Block::STILL_WATER", "new StructureTemplate(5, 5, 5, $blocks)"] as $required){
    if(strpos($vanillaTemplateSource, $required) === false){
        throw new RuntimeException("Legacy desert well template is missing: " . $required);
    }
}

$densitySource = file_get_contents($root . "/src/pocketmine/level/generator/density3d/Density3D.php");
foreach([
    'or $localX > 15',
    'or $localZ > 15',
    'or $worldY < 1 or $worldY > 126',
    '$chunk->setBlock('
] as $required){
    if(strpos($templateSource, $required) === false){
        throw new RuntimeException("Structure chunk/height boundary protection is missing: " . $required);
    }
}
foreach([
    "private function populateBiomeStructures",
    "VanillaStructureTemplates::desertWell()",
    '$surface[1] !== Block::SAND',
    '$surface[0] !== $surfaceY',
    '$this->populateBiomeStructures($chunk, $chunkX, $chunkZ)'
] as $required){
    if(strpos($densitySource, $required) === false){
        throw new RuntimeException("Desert structure integration is missing: " . $required);
    }
}

$densitySource = file_get_contents($root . "/src/pocketmine/level/generator/density3d/Density3D.php");
$biomeSource = file_get_contents($root . "/src/pocketmine/level/generator/biome/Biome.php");
$saplingSource = file_get_contents($root . "/src/pocketmine/block/Sapling.php");
$blockSource = file_get_contents($root . "/src/pocketmine/block/Block.php");

foreach([
    [$densitySource, $biomeSource, "Biome", "Biome"],
    [$densitySource, $saplingSource, "Sapling", "Sapling"],
    [$densitySource, $blockSource, "Block", "Block"]
] as $check){
    preg_match_all('/const\\s+([A-Z0-9_]+)\\s*=/', $check[1], $constantMatches);
    $defined = array_fill_keys($constantMatches[1], true);
    preg_match_all('/' . $check[2] . '::([A-Z0-9_]+)/', $check[0], $referenceMatches);
    foreach(array_unique($referenceMatches[1]) as $constant){
        if(!isset($defined[$constant])){
            throw new RuntimeException($check[3] . " constant referenced by Density3D does not exist: " . $constant);
        }
    }
}

echo "Structure template and desert well tests passed" . PHP_EOL;
