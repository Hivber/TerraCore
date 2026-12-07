<?php

/*
 * DensityRidgesFolded formula adapted from PowerNukkitX:
 * https://github.com/PowerNukkitX/PowerNukkitX
 *
 * Original source: org.powernukkitx.level.generator.densityfunction.DensityRidgesFolded
 * PowerNukkitX is licensed under GNU LGPL version 3.
 */

namespace pocketmine\\level\\generator\\density3d;

/**
 * PowerNukkitX overworld folded-ridges density transform.
 *
 * Kept as a pure function so the terrain graph can compose it with
 * continents/erosion splines without introducing a 2D heightmap.
 */
final class DensityRidgesFolded{

    private function __construct(){
    }

    public static function apply(float $ridges) : float{
        return -3.0 * (-0.33333334 + abs(-0.6666667 + abs($ridges)));
    }
}
