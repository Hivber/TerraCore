<?php

require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/CubicSpline.php";
require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/DensityRidgesFolded.php";
require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/PowerNukkitXClimateSpline.php";
require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/PowerNukkitXOffsetSpline.php";

use pocketmine\level\generator\density3d\DensityRidgesFolded;
use pocketmine\level\generator\density3d\PowerNukkitXClimateSpline;
use pocketmine\level\generator\density3d\PowerNukkitXOffsetSpline;

$model = new PowerNukkitXClimateSpline();
$offsetModel = new PowerNukkitXOffsetSpline();
$climates = [
    ["continents" => -0.30, "erosion" => -0.55, "weirdness" => -0.70, "peaksAndValleys" => 1.0],
    ["continents" => -0.05, "erosion" => -0.20, "weirdness" => 0.00, "peaksAndValleys" => -1.0],
    ["continents" => 0.18, "erosion" => 0.20, "weirdness" => 0.35, "peaksAndValleys" => 0.30],
    ["continents" => 0.75, "erosion" => 0.60, "weirdness" => 0.80, "peaksAndValleys" => -0.60]
];

foreach($climates as $climate){
    $climate["ridgesFolded"] = DensityRidgesFolded::apply($climate["weirdness"]);
    $factor = $model->factor($climate);
    $jaggedness = $model->jaggedness($climate);
    $offset = $offsetModel->offset($climate);
    if(!is_finite($factor) or $factor < 2.0 or $factor > 7.0){
        throw new RuntimeException("PowerNukkitX factor outside expected overworld range: " . $factor);
    }
    if(!is_finite($jaggedness) or $jaggedness < -0.01 or $jaggedness > 0.70){
        throw new RuntimeException("PowerNukkitX jaggedness outside expected overworld range: " . $jaggedness);
    }
    if(!is_finite($offset) or $offset < -0.90 or $offset > 1.20){
        throw new RuntimeException("PowerNukkitX offset outside expected overworld range: " . $offset);
    }
}

$serialized = serialize($model);
$restored = unserialize($serialized);
$restoredOffset = unserialize(serialize($offsetModel));
$sample = $climates[2];
if(abs($model->factor($sample) - $restored->factor($sample)) >= 0.000001){
    throw new RuntimeException("Serialized factor spline graph changed its result");
}
if(abs($model->jaggedness($sample) - $restored->jaggedness($sample)) >= 0.000001){
    throw new RuntimeException("Serialized jaggedness spline graph changed its result");
}
if(abs($offsetModel->offset($sample) - $restoredOffset->offset($sample)) >= 0.000001){
    throw new RuntimeException("Serialized offset spline graph changed its result");
}

echo "PowerNukkitX climate spline graph regression tests passed\n";
