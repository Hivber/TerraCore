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
    [-1.0, -0.99999988],
    [-0.6666667, -1.00000002],
    [0.0, -0.99999988],
    [0.6666667, -1.00000002],
    [1.0, -0.99999988],
    [2.0, -3.00000012]
];
foreach($cases as $case){
    assertRidgesNear($case[1], DensityRidgesFolded::apply($case[0]), "folded ridges at " . $case[0]);
}

echo "PowerNukkitX folded-ridges regression tests passed\\n";
