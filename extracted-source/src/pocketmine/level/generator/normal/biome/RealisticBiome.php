<?php

namespace pocketmine\\level\\generator\\normal\\biome;

use pocketmine\\block\\Block;
use pocketmine\\level\\generator\\populator\\TallGrass;
use pocketmine\\level\\generator\\populator\\Tree;
use pocketmine\\block\\Sapling;

/**
 * Lightweight biome profiles used by the experimental Realistic generator.
 * They reuse the PE 0.14 block and populator implementations and do not
 * change the legacy Normal generator's biome selection.
 */
class RealisticBiome extends NormalBiome{

    public function __construct($name, $temperature, $rainfall, $surfaceBlock = Block::GRASS, $fillerBlock = Block::DIRT, $treeType = null, $treeAmount = 0, $grassAmount = 0){
        $this->name = $name;
        $this->temperature = $temperature;
        $this->rainfall = $rainfall;
        $this->setElevation(62, 90);

        $cover = Block::get($surfaceBlock, 0);
        $filler = Block::get($fillerBlock, 0);
        $this->setGroundCover([$cover, $filler, $filler, $filler, $filler]);

        if($treeType !== null and $treeAmount > 0){
            $trees = new Tree($treeType);
            $trees->setBaseAmount($treeAmount);
            $this->addPopulator($trees);
        }

        if($grassAmount > 0){
            $grass = new TallGrass();
            $grass->setBaseAmount($grassAmount);
            $this->addPopulator($grass);
        }
    }

    private $name;

    public function getName() : string{
        return $this->name;
    }
}
