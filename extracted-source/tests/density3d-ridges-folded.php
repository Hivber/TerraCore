<?php
/*
 * Regression tests for the PowerNukkitX-derived folded-ridges transform.
 */

require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/DensityRidgesFolded.php";

use pocketmine\\level\\generator\\density3d\\DensityRidgesFolded;

function assertRidgesNear($expected, $actual, $label){
    if(!is_finite($actual) or abs($expected - $actual) > 0.000001){
        throw new RuntimeException($label . ": expected " . $expected . ", got " . $actual);
    }
}

$cases = [
    [-1.0, 0.0],
    [-0.6666667, -1.0],
    [0.0, -1.0],
    [0.6666667, 1.0],
    [1.0, 0.0],
    [2.0, -3.0]
];
foreach($cases as $case){
    assertRidgesNear($case[1], DensityRidgesFolded::apply($case[0]), "folded ridges at " . $case[0]);
}

echo "PowerNukkitX folded-ridges regression tests passed\\n";
