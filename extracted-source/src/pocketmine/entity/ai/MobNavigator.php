<?php

/*
 * TerraCore's server-side entity navigation adapter.
 * It converts loaded 0.14.x world blocks into a bounded A* walkability grid.
 */

namespace pocketmine\entity\ai;

use pocketmine\block\Block;
use pocketmine\level\Level;
use pocketmine\math\Vector3;

class MobNavigator{

    /**
     * Returns a path of block-center Vector3 waypoints. Unloaded chunks are
     * treated as unavailable; pathfinding never forces chunk generation.
     *
     * @return Vector3[]
     */
    public static function findPath(Level $level, Vector3 $from, Vector3 $to, $maxNodes = 512, $maxDistance = 24) : array{
        $start = self::findStandPosition($level, (int) floor($from->x), (int) floor($from->y), (int) floor($from->z));
        $goal = self::findStandPosition($level, (int) floor($to->x), (int) floor($to->y), (int) floor($to->z));

        if($start === null or $goal === null){
            return [];
        }

        $canOccupy = function($x, $y, $z) use ($level){
            return self::canOccupy($level, $x, $y, $z);
        };

        $gridPath = AStarPathfinder::findPath($start, $goal, $canOccupy, $maxNodes, $maxDistance);
        $path = [];
        foreach($gridPath as $point){
            $path[] = new Vector3($point[0] + 0.5, $point[1], $point[2] + 0.5);
        }

        return $path;
    }

    /**
     * Finds a nearby stable feet position for an entity or target.
     *
     * @return int[]|null
     */
    private static function findStandPosition(Level $level, $x, $y, $z){
        $verticalOffsets = [0, 1, -1, 2, -2, -3];
        foreach($verticalOffsets as $offset){
            $candidateY = $y + $offset;
            if(self::canOccupy($level, $x, $candidateY, $z)){
                return [$x, $candidateY, $z];
            }
        }

        return null;
    }

    /**
     * Checks two-block body clearance and a solid, non-hazardous floor.
     */
    private static function canOccupy(Level $level, $x, $y, $z) : bool{
        if($y < 1 or $y > 125){
            return false;
        }

        $feet = self::getBlockAt($level, $x, $y, $z);
        $head = self::getBlockAt($level, $x, $y + 1, $z);
        $floor = self::getBlockAt($level, $x, $y - 1, $z);

        if($feet === null or $head === null or $floor === null){
            return false;
        }

        if(!self::isPassable($feet) or !self::isPassable($head)){
            return false;
        }

        if(self::isHazardous($floor) or !self::isSolidSupport($floor)){
            return false;
        }

        return true;
    }

    /**
     * Reads only already-loaded chunks. This prevents navigation queries
     * from synchronously loading or generating distant terrain.
     */
    private static function getBlockAt(Level $level, $x, $y, $z){
        if($y < 0 or $y > 127){
            return null;
        }

        $chunk = $level->getChunk($x >> 4, $z >> 4, false);
        if($chunk === null){
            return null;
        }

        $localX = $x & 0x0f;
        $localZ = $z & 0x0f;
        $id = $chunk->getBlockId($localX, $y, $localZ);
        $meta = $chunk->getBlockData($localX, $y, $localZ);

        return Block::get($id, $meta);
    }

    private static function isHazardous(Block $block) : bool{
        return in_array($block->getId(), [
            Block::LAVA,
            Block::STILL_LAVA,
            Block::FIRE,
            Block::CACTUS
        ], true);
    }

    private static function isPassable(Block $block) : bool{
        $id = $block->getId();
        if($id === Block::WATER or $id === Block::STILL_WATER or self::isHazardous($block)){
            return false;
        }

        return !$block->isSolid();
    }

    private static function isSolidSupport(Block $block) : bool{
        $id = $block->getId();
        if($id === Block::WATER or $id === Block::STILL_WATER){
            return false;
        }

        return $block->isSolid();
    }
}
