<?php

/*
 * PowerNukkitX overworld factor and jaggedness spline graph adapted to PHP.
 * Original sources:
 * https://github.com/PowerNukkitX/PowerNukkitX/blob/beta/src/main/java/org/powernukkitx/level/generator/densityfunction/DensityFactor.java
 * https://github.com/PowerNukkitX/PowerNukkitX/blob/beta/src/main/java/org/powernukkitx/level/generator/densityfunction/DensityJaggedness.java
 *
 * PowerNukkitX is licensed under GNU LGPL version 3. This adaptation retains
 * the original control points and derivatives. The input climate array uses
 * continents, erosion, weirdness and peaksAndValleys as its spline axes.
 */

namespace pocketmine\level\generator\density3d;

final class PowerNukkitXClimateSpline{

    /** @var CubicSpline */
    private $factor;
    /** @var CubicSpline */
    private $jaggedness;

    public function __construct(){
        $this->factor = $this->buildFactorSpline();
        $this->jaggedness = $this->buildJaggednessSpline();
    }

    private static function spline($axis, array $points) : CubicSpline{
        return CubicSpline::create($axis, $points);
    }

    private function buildFactorSpline() : CubicSpline{
        $ridgesA = self::spline("weirdness", [
            [-0.2, 6.3, 0.0], [0.2, 6.25, 0.0]
        ]);
        $ridgesB = self::spline("weirdness", [
            [-0.05, 6.3, 0.0], [0.05, 2.67, 0.0]
        ]);
        $ridgesC = self::spline("weirdness", [
            [-0.05, 2.67, 0.0], [0.05, 6.3, 0.0]
        ]);
        $ridgesD = self::spline("weirdness", [
            [-0.2, 6.3, 0.0], [0.2, 5.47, 0.0]
        ]);
        $ridgesE = self::spline("weirdness", [
            [-0.2, 6.3, 0.0], [0.2, 5.08, 0.0]
        ]);
        $ridgesF = self::spline("weirdness", [
            [-0.2, 6.3, 0.0], [0.2, 4.69, 0.0]
        ]);
        $ridgesG = self::spline("weirdness", [
            [0.0, 6.25, 0.0], [0.1, 0.625, 0.0]
        ]);
        $ridgesH = self::spline("weirdness", [
            [0.0, 5.47, 0.0], [0.1, 0.625, 0.0]
        ]);
        $ridgesI = self::spline("weirdness", [
            [0.0, 5.08, 0.0], [0.1, 0.625, 0.0]
        ]);

        $ridgesFoldedA = self::spline("ridgesFolded", [
            [-0.9, 6.25, 0.0], [-0.69, $ridgesG, 0.0]
        ]);
        $ridgesFoldedB = self::spline("ridgesFolded", [
            [-0.9, 5.47, 0.0], [-0.69, $ridgesH, 0.0]
        ]);
        $ridgesFoldedC = self::spline("ridgesFolded", [
            [-0.9, 5.08, 0.0], [-0.69, $ridgesI, 0.0]
        ]);
        $ridgesFoldedD = self::spline("ridgesFolded", [
            [0.45, $ridgesF, 0.0], [0.7, 1.56, 0.0]
        ]);
        $ridgesFoldedE = self::spline("ridgesFolded", [
            [-0.7, $ridgesF, 0.0], [-0.15, 1.37, 0.0]
        ]);

        $erosion1 = self::spline("erosion", [
            [-0.6, $ridgesA, 0.0], [-0.5, $ridgesB, 0.0],
            [-0.35, $ridgesA, 0.0], [-0.25, $ridgesA, 0.0],
            [-0.1, $ridgesC, 0.0], [0.03, $ridgesA, 0.0],
            [0.35, 6.25, 0.0], [0.45, $ridgesFoldedA, 0.0],
            [0.55, $ridgesFoldedA, 0.0], [0.62, 6.25, 0.0]
        ]);
        $erosion2 = self::spline("erosion", [
            [-0.6, $ridgesD, 0.0], [-0.5, $ridgesB, 0.0],
            [-0.35, $ridgesD, 0.0], [-0.25, $ridgesD, 0.0],
            [-0.1, $ridgesC, 0.0], [0.03, $ridgesD, 0.0],
            [0.35, 5.47, 0.0], [0.45, $ridgesFoldedB, 0.0],
            [0.55, $ridgesFoldedB, 0.0], [0.62, 5.47, 0.0]
        ]);
        $erosion3 = self::spline("erosion", [
            [-0.6, $ridgesE, 0.0], [-0.5, $ridgesB, 0.0],
            [-0.35, $ridgesE, 0.0], [-0.25, $ridgesE, 0.0],
            [-0.1, $ridgesC, 0.0], [0.03, $ridgesE, 0.0],
            [0.35, 5.08, 0.0], [0.45, $ridgesFoldedC, 0.0],
            [0.55, $ridgesFoldedC, 0.0], [0.62, 5.08, 0.0]
        ]);
        $erosion4 = self::spline("erosion", [
            [-0.6, $ridgesF, 0.0], [-0.5, $ridgesB, 0.0],
            [-0.35, $ridgesF, 0.0], [-0.25, $ridgesF, 0.0],
            [-0.1, $ridgesC, 0.0], [0.03, $ridgesF, 0.0],
            [0.05, $ridgesFoldedD, 0.0], [0.4, $ridgesFoldedD, 0.0],
            [0.45, $ridgesFoldedE, 0.0], [0.55, $ridgesFoldedE, 0.0],
            [0.58, 4.69, 0.0]
        ]);

        return self::spline("continents", [
            [-0.19, 3.95, 0.0],
            [-0.15, $erosion1, 0.0],
            [-0.1, $erosion2, 0.0],
            [0.03, $erosion3, 0.0],
            [0.06, $erosion4, 0.0]
        ]);
    }

    private function buildJaggednessSpline() : CubicSpline{
        $ridges1 = self::spline("weirdness", [
            [-0.01, 0.63, 0.0], [0.01, 0.3, 0.0]
        ]);
        $ridges2 = self::spline("weirdness", [
            [-0.01, 0.315, 0.0], [0.01, 0.15, 0.0]
        ]);
        $ridges3 = self::spline("weirdness", [
            [-0.01, 0.315, 0.0], [0.01, 0.15, 0.0]
        ]);
        $ridges4 = self::spline("weirdness", [
            [-0.01, 0.63, 0.0], [0.01, 0.3, 0.0]
        ]);
        $ridges5 = self::spline("weirdness", [
            [-0.01, 0.63, 0.0], [0.01, 0.3, 0.0]
        ]);
        $ridges6 = self::spline("weirdness", [
            [-0.01, 0.63, 0.0], [0.01, 0.3, 0.0]
        ]);

        $folded1 = self::spline("ridgesFolded", [
            [0.19999999, 0.0, 0.0], [0.44999996, 0.0, 0.0],
            [1.0, $ridges1, 0.0]
        ]);
        $folded2 = self::spline("ridgesFolded", [
            [0.19999999, 0.0, 0.0], [0.44999996, 0.0, 0.0],
            [1.0, $ridges2, 0.0]
        ]);
        $folded3 = self::spline("ridgesFolded", [
            [0.19999999, 0.0, 0.0], [0.44999996, 0.0, 0.0],
            [1.0, $ridges3, 0.0]
        ]);
        $folded4 = self::spline("ridgesFolded", [
            [0.19999999, 0.0, 0.0], [0.44999996, $ridges4, 0.0],
            [1.0, $ridges5, 0.0]
        ]);
        $folded5 = self::spline("ridgesFolded", [
            [0.19999999, 0.0, 0.0], [0.44999996, 0.0, 0.0],
            [1.0, $ridges6, 0.0]
        ]);

        $erosion1 = self::spline("erosion", [
            [-1.0, $folded1, 0.0], [-0.78, $folded2, 0.0],
            [-0.5775, $folded3, 0.0], [-0.375, 0.0, 0.0]
        ]);
        $erosion2 = self::spline("erosion", [
            [-1.0, $folded4, 0.0], [-0.78, $folded5, 0.0],
            [-0.5775, $folded5, 0.0], [-0.375, 0.0, 0.0]
        ]);

        return self::spline("continents", [
            [-0.11, 0.0, 0.0],
            [0.03, $erosion1, 0.0],
            [0.65, $erosion2, 0.0]
        ]);
    }

    public function factor(array $climate) : float{
        return $this->factor->apply($climate);
    }

    public function jaggedness(array $climate) : float{
        return $this->jaggedness->apply($climate);
    }
}
