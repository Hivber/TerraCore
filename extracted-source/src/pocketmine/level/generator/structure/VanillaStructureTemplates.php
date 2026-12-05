<?php

/*
 * Small legacy-client-safe vanilla structure templates.
 */

namespace pocketmine\level\generator\structure;

use pocketmine\block\Block;

class VanillaStructureTemplates{

    /**
     * Classic desert well assembled only from PE 0.14-compatible sandstone
     * and still-water blocks. The template footprint is 5x5x5.
     */
    public static function desertWell() : StructureTemplate{
        static $template = null;
        if($template instanceof StructureTemplate){
            return $template;
        }

        $blocks = [];

        // Sandstone foundation.
        for($x = 0; $x < 5; ++$x){
            for($z = 0; $z < 5; ++$z){
                $blocks[] = [$x, 0, $z, Block::SANDSTONE, 0];
            }
        }

        // Low perimeter walls and four corner supports.
        for($x = 0; $x < 5; ++$x){
            for($z = 0; $z < 5; ++$z){
                if($x === 0 or $x === 4 or $z === 0 or $z === 4){
                    $blocks[] = [$x, 1, $z, Block::SANDSTONE, 0];
                }
            }
        }

        foreach([[0, 0], [0, 4], [4, 0], [4, 4]] as $corner){
            for($y = 2; $y <= 3; ++$y){
                $blocks[] = [$corner[0], $y, $corner[1], Block::SANDSTONE, 0];
            }
        }

        // A shallow central water basin. Its surrounding wall is solid.
        for($x = 1; $x <= 3; ++$x){
            for($z = 1; $z <= 3; ++$z){
                $blocks[] = [$x, 1, $z, Block::STILL_WATER, 0];
            }
        }

        // Open sandstone roof ring, leaving the water visible from above.
        for($x = 0; $x < 5; ++$x){
            $blocks[] = [$x, 4, 0, Block::SANDSTONE, 0];
            $blocks[] = [$x, 4, 4, Block::SANDSTONE, 0];
        }
        for($z = 1; $z < 4; ++$z){
            $blocks[] = [0, 4, $z, Block::SANDSTONE, 0];
            $blocks[] = [4, 4, $z, Block::SANDSTONE, 0];
        }

        $template = new StructureTemplate(5, 5, 5, $blocks);
        return $template;
    }
}
