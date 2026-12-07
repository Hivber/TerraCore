<?php
/*
 * Regression tests for the PowerNukkitX-derived CubicSpline implementation.
 */

require_once dirname(__DIR__) . "/src/pocketmine/level/generator/density3d/CubicSpline.php";

use pocketmine\level\generator\density3d\CubicSpline;

function assertSplineNear($expected, $actual, $label){
    if(!is_finite($actual) or abs($expected - $actual) > 0.000001){
        throw new RuntimeException($label . ": expected " . $expected . ", got " . $actual);
    }
}

$spline = new CubicSpline(function($input){
    return $input;
}, [
    [1.0, 10.0, 0.0],
    [-1.0, 2.0, 0.0]
]);

assertSplineNear(2.0, $spline->apply(-1.0), "lower knot");
assertSplineNear(10.0, $spline->apply(1.0), "upper knot");
assertSplineNear(6.0, $spline->apply(0.0), "midpoint");
assertSplineNear(2.0, $spline->apply(-2.0), "lower constant extension");
assertSplineNear(10.0, $spline->apply(2.0), "upper constant extension");
assertSplineNear(2.0, $spline->minValue(), "minimum bound");
assertSplineNear(10.0, $spline->maxValue(), "maximum bound");

$linear = new CubicSpline(function($input){
    return $input;
}, [
    [0.0, 0.0, 1.0],
    [2.0, 2.0, 1.0]
]);
assertSplineNear(-1.0, $linear->apply(-1.0), "linear lower extrapolation");
assertSplineNear(3.0, $linear->apply(3.0), "linear upper extrapolation");
assertSplineNear(0.75, $linear->apply(0.75), "linear interpolation");

$inner = new CubicSpline(function($input){
    return $input["detail"];
}, [
    [0.0, 0.0, 0.0],
    [2.0, 4.0, 0.0]
]);
$nested = new CubicSpline(function($input){
    return $input["climate"];
}, [
    [-1.0, 0.0, 0.0],
    [1.0, $inner, 0.0]
]);
assertSplineNear(3.375, $nested->apply(["climate" => 1.0, "detail" => 1.5]), "nested spline value");
assertSplineNear(4.0, $nested->maxValue(), "nested spline maximum bound");

$sorted = new CubicSpline(function($input){
    return $input;
}, [
    [2.0, 20.0, 0.0],
    [0.0, 0.0, 0.0],
    [1.0, 10.0, 0.0]
]);
assertSplineNear(10.0, $sorted->apply(1.0), "input point sorting");

$failed = false;
try{
    new CubicSpline(function($input){ return $input; }, [
        [0.0, 0.0, 0.0],
        [0.0, 1.0, 0.0]
    ]);
}catch(InvalidArgumentException $e){
    $failed = true;
}
if(!$failed){
    throw new RuntimeException("Duplicate spline locations must be rejected");
}

echo "PowerNukkitX-derived CubicSpline regression tests passed\n";
