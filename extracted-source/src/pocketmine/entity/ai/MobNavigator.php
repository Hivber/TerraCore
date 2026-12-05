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

        // An A* expansion revisits many neighboring voxels. Cache each
        // three-block body-clearance result for this search only.
        $occupancyCache = [];
        $canOccupy = function($x, $y, $z) use ($level, &$occupancyCache){
            $key = $x . ":" . $y . ":" . $z;
            if(array_key_exists($key, $occupancyCache)){
                return $occupancyCache[$key];
            }

            $result = self::canOccupy($level, $x, $y, $z);
            if(count($occupancyCache) < 20000){
                $occupancyCache[$key] = $result;
            }

            return $result;
        };

        $gridPath = AStarPathfinder::findPath($start, $goal, $canOccupy, $maxNodes, $maxDistance);
        $path = [];
        foreach($gridPath as $point){
            $path[] = new Vector3($point[0] + 0.5, $point[1], $point[2] + 0.5);
        }

        return $path;
    }

    /**
     * Requests a bounded path for a passive mob's current random-walk heading.
     * The goal is projected several blocks in the chosen direction; normal
     * path caching and unloaded-chunk safeguards still apply.
     *
     * @return Vector3|null
     */
    public static function getWanderWaypoint(Level $level, Vector3 $from, $directionX, $directionZ, array &$state, $maxNodes = 256, $maxDistance = 12){
        $magnitude = sqrt($directionX * $directionX + $directionZ * $directionZ);
        if($magnitude < 0.01){
            return null;
        }

        $goalDistance = 7.0;
        $goal = new Vector3(
            $from->x + ($directionX / $magnitude) * $goalDistance,
            $from->y,
            $from->z + ($directionZ / $magnitude) * $goalDistance
        );

        return self::getNextWaypoint($level, $from, $goal, $state, $maxNodes, $maxDistance);
    }

    /**
     * Returns the next cached waypoint for a moving mob. Paths are rebuilt
     * when the target moves, the route is invalidated or the previous route
     * has been consumed. Failed searches are briefly throttled per mob.
     *
     * @return Vector3|null
     */
    public static function getNextWaypoint(Level $level, Vector3 $from, Vector3 $to, array &$state, $maxNodes = 512, $maxDistance = 24){
        $targetMoved = !isset($state["navTargetX"]) or !isset($state["navTargetY"]) or !isset($state["navTargetZ"]);
        if(!$targetMoved){
            $targetDeltaX = $to->x - $state["navTargetX"];
            $targetDeltaY = $to->y - $state["navTargetY"];
            $targetDeltaZ = $to->z - $state["navTargetZ"];
            $horizontalTargetMoved = ($targetDeltaX * $targetDeltaX + $targetDeltaZ * $targetDeltaZ) >= 6.25;
            $verticalTargetMoved = abs($targetDeltaY) >= 1.5;
            $targetMoved = $horizontalTargetMoved or $verticalTargetMoved;
        }

        $pathMissing = !isset($state["navPath"]) or !is_array($state["navPath"]) or count($state["navPath"]) === 0;

        // Knockback, teleportation or an external position correction can
        // move a mob away from the route. Do not keep following stale nodes.
        $positionShifted = false;
        if(isset($state["navLastX"], $state["navLastY"], $state["navLastZ"])){
            $moveX = $from->x - $state["navLastX"];
            $moveY = $from->y - $state["navLastY"];
            $moveZ = $from->z - $state["navLastZ"];
            $positionShifted = ($moveX * $moveX + $moveY * $moveY + $moveZ * $moveZ) >= 2.25;
        }
        $state["navLastX"] = $from->x;
        $state["navLastY"] = $from->y;
        $state["navLastZ"] = $from->z;

        $invalidated = ((isset($state["navInvalid"]) and $state["navInvalid"] === true) or $positionShifted);
        if($positionShifted){
            $state["navPath"] = [];
            $state["navPathIndex"] = 0;
        }

        if($targetMoved or $pathMissing or $invalidated){
            if(!$targetMoved and !$invalidated and isset($state["navRetry"]) and $state["navRetry"] > 0){
                --$state["navRetry"];
                return null;
            }

            $state["navPath"] = self::findPath($level, $from, $to, $maxNodes, $maxDistance);
            $state["navPathIndex"] = 0;
            $state["navTargetX"] = $to->x;
            $state["navTargetY"] = $to->y;
            $state["navTargetZ"] = $to->z;
            $state["navInvalid"] = false;

            if(count($state["navPath"]) === 0){
                $state["navRetry"] = 8;
                return null;
            }

            $state["navRetry"] = 0;
        }

        $path = $state["navPath"];
        $index = isset($state["navPathIndex"]) ? (int) $state["navPathIndex"] : 0;

        while($index < count($path)){
            $waypoint = $path[$index];
            $deltaX = $waypoint->x - $from->x;
            $deltaZ = $waypoint->z - $from->z;
            $horizontalDistanceSquared = $deltaX * $deltaX + $deltaZ * $deltaZ;

            if($horizontalDistanceSquared <= 0.1225 and abs($waypoint->y - $from->y) <= 0.9){
                ++$index;
            }else{
                break;
            }
        }

        $state["navPathIndex"] = $index;
        if($index >= count($path)){
            $state["navPath"] = [];
            $state["navPathIndex"] = 0;
            return null;
        }

        return $path[$index];
    }

    /**
     * Marks a cached route as blocked so it is recalculated on the next query.
     */
    public static function invalidatePath(array &$state){
        $state["navPath"] = [];
        $state["navPathIndex"] = 0;
        $state["navRetry"] = 0;
        $state["navInvalid"] = true;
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
