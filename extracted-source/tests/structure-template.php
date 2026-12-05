<?php
/*
 * Regression tests for validated, rotatable, chunk-bounded structure templates.
 */

/* Minimal vanilla block constants keep this isolated test independent of the server bootstrap. */
namespace pocketmine\block{
    class Block{
        const SANDSTONE = 24;
        const STILL_WATER = 9;
        const MOSS_STONE = 48;
        const COBBLESTONE = 4;
        const TORCH = 50;
    }
}

namespace{
    use pocketmine\level\generator\structure\StructureTemplate;
    use pocketmine\level\generator\structure\VanillaStructureTemplates;

    require_once dirname(__DIR__) . "/src/pocketmine/level/generator/structure/StructureTemplate.php";
    require_once dirname(__DIR__) . "/src/pocketmine/level/generator/structure/VanillaStructureTemplates.php";

    $template = VanillaStructureTemplates::desertWell();
    if($template->getSizeX() !== 5 or $template->getSizeY() !== 5
        or $template->getSizeZ() !== 5 or $template->getBlockCount() !== 74){
        throw new RuntimeException("Desert well template dimensions or block count changed unexpectedly");
    }

    $ruin = VanillaStructureTemplates::mossyRuin();
    if($ruin->getSizeX() !== 5 or $ruin->getSizeY() !== 3
        or $ruin->getSizeZ() !== 5 or $ruin->getBlockCount() !== 38){
        throw new RuntimeException("Mossy ruin template dimensions or block count changed unexpectedly");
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
    }catch(\InvalidArgumentException $e){
        $invalidRejected = true;
    }
    if(!$invalidRejected){
        throw new RuntimeException("Out-of-bounds template blocks were accepted");
    }

    $duplicateRejected = false;
    try{
        new StructureTemplate(1, 1, 1, [[0, 0, 0, 1, 0], [0, 0, 0, 2, 0]]);
    }catch(\InvalidArgumentException $e){
        $duplicateRejected = true;
    }
    if(!$duplicateRejected){
        throw new RuntimeException("Duplicate template coordinates were accepted");
    }

    $root = dirname(__DIR__);
    $templateSource = file_get_contents($root . "/src/pocketmine/level/generator/structure/StructureTemplate.php");
    $vanillaTemplateSource = file_get_contents($root . "/src/pocketmine/level/generator/structure/VanillaStructureTemplates.php");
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

    foreach(["Block::SANDSTONE", "Block::STILL_WATER", "Block::MOSS_STONE", "Block::COBBLESTONE", "Block::TORCH", 'new StructureTemplate(5, 5, 5, $blocks)', 'new StructureTemplate(5, 3, 5, $blocks)'] as $required){
        if(strpos($vanillaTemplateSource, $required) === false){
            throw new RuntimeException("Legacy desert well template is missing: " . $required);
        }
    }

    foreach([
        "private function populateBiomeStructures",
        "VanillaStructureTemplates::desertWell()",
        "private function populateForestRuin",
        "VanillaStructureTemplates::mossyRuin()",
        '$surface[1] !== Block::SAND',
        '$surface[0] !== $surfaceY',
        '$this->populateBiomeStructures($chunk, $chunkX, $chunkZ)'
    ] as $required){
        if(strpos($densitySource, $required) === false){
            throw new RuntimeException("Desert structure integration is missing: " . $required);
        }
    }

    $biomeSource = file_get_contents($root . "/src/pocketmine/level/generator/biome/Biome.php");
    $saplingSource = file_get_contents($root . "/src/pocketmine/block/Sapling.php");
    $blockSource = file_get_contents($root . "/src/pocketmine/block/Block.php");

    foreach([
        [$densitySource, $biomeSource, "Biome"],
        [$densitySource, $saplingSource, "Sapling"],
        [$densitySource, $blockSource, "Block"]
    ] as $check){
        preg_match_all('/const\\\\s+([A-Z0-9_]+)\\\\s*=/', $check[1], $constantMatches);
        $defined = array_fill_keys($constantMatches[1], true);
        preg_match_all('/' . $check[2] . '::([A-Z0-9_]+)/', $check[0], $referenceMatches);
        foreach(array_unique($referenceMatches[1]) as $constant){
            if(!isset($defined[$constant])){
                throw new RuntimeException($check[2] . " constant referenced by Density3D does not exist: " . $constant);
            }
        }
    }

    echo "Structure template and desert well tests passed" . PHP_EOL;
}
