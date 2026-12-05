<?php

/*
 * TerraCore bounded voxel A* pathfinder.
 *
 * This class is independent of entity movement and client protocol details.
 * Callers provide a walkability predicate for the target entity's body size.
 */

namespace pocketmine\entity\ai;

class AStarPathfinder{

    /**
     * Finds a bounded path through a voxel walkability grid.
     *
     * Coordinates are integer feet positions [x, y, z]. The predicate must
     * return true only when the entity can safely occupy the requested cell.
     *
     * The search supports one-block steps upward and drops of up to three
     * blocks. Diagonal movement is rejected if either orthogonal side cell is
     * blocked, preventing corner cutting.
     *
     * @param int[] $start
     * @param int[] $goal
     * @param callable $canOccupy
     * @param int $maxNodes
     * @param int $maxDistance
     * @return int[][]
     */
    public static function findPath(array $start, array $goal, callable $canOccupy, $maxNodes = 512, $maxDistance = 24) : array{
        if(count($start) < 3 or count($goal) < 3){
            return [];
        }

        $start = [(int) $start[0], (int) $start[1], (int) $start[2]];
        $goal = [(int) $goal[0], (int) $goal[1], (int) $goal[2]];

        if($start === $goal){
            return [];
        }

        $maxNodes = max(1, min(4096, (int) $maxNodes));
        $maxDistance = max(1, min(64, (int) $maxDistance));

        if(abs($goal[0] - $start[0]) > $maxDistance
            or abs($goal[2] - $start[2]) > $maxDistance){
            return [];
        }

        if(!call_user_func($canOccupy, $start[0], $start[1], $start[2])
            or !call_user_func($canOccupy, $goal[0], $goal[1], $goal[2])){
            return [];
        }

        $open = new \SplPriorityQueue();
        $open->setExtractFlags(\SplPriorityQueue::EXTR_DATA);

        $startKey = self::key($start[0], $start[1], $start[2]);
        $goalKey = self::key($goal[0], $goal[1], $goal[2]);

        $open->insert($startKey, [
            -self::heuristic($start, $goal),
            0.0,
            -$start[0],
            -$start[1],
            -$start[2]
        ]);
        $positions = [$startKey => $start];
        $cameFrom = [];
        $scores = [$startKey => 0.0];
        $closed = [];

        $directions = [
            [-1, -1], [0, -1], [1, -1],
            [-1, 0],           [1, 0],
            [-1, 1],  [0, 1],  [1, 1]
        ];
        $verticalOffsets = [1, 0, -1, -2, -3];
        $expanded = 0;

        while(!$open->isEmpty() and $expanded < $maxNodes){
            $currentKey = $open->extract();
            if(isset($closed[$currentKey])){
                continue;
            }

            if($currentKey === $goalKey){
                return self::reconstructPath($cameFrom, $positions, $startKey, $goalKey);
            }

            $closed[$currentKey] = true;
            ++$expanded;

            $current = $positions[$currentKey];
            foreach($directions as $direction){
                $nextX = $current[0] + $direction[0];
                $nextZ = $current[2] + $direction[1];

                if(abs($nextX - $start[0]) > $maxDistance
                    or abs($nextZ - $start[2]) > $maxDistance){
                    continue;
                }

                foreach($verticalOffsets as $verticalOffset){
                    $nextY = $current[1] + $verticalOffset;
                    if($nextY < 1 or $nextY > 125){
                        continue;
                    }

                    if(!call_user_func($canOccupy, $nextX, $nextY, $nextZ)){
                        continue;
                    }

                    // Diagonal movement must have clearance on both sides.
                    if($direction[0] !== 0 and $direction[1] !== 0){
                        if(!call_user_func($canOccupy, $current[0] + $direction[0], $nextY, $current[2])
                            or !call_user_func($canOccupy, $current[0], $nextY, $current[2] + $direction[1])){
                            continue;
                        }
                    }

                    $neighbor = [$nextX, $nextY, $nextZ];
                    $neighborKey = self::key($nextX, $nextY, $nextZ);
                    if(isset($closed[$neighborKey])){
                        continue;
                    }

                    $horizontalCost = ($direction[0] !== 0 and $direction[1] !== 0) ? 1.41421356237 : 1.0;
                    $movementCost = $horizontalCost + abs($verticalOffset) * 0.65;
                    $tentativeScore = $scores[$currentKey] + $movementCost;

                    if(isset($scores[$neighborKey]) and $tentativeScore >= $scores[$neighborKey]){
                        continue;
                    }

                    $cameFrom[$neighborKey] = $currentKey;
                    $positions[$neighborKey] = $neighbor;
                    $scores[$neighborKey] = $tentativeScore;
                    // Stable tie-breaking keeps equal-cost routes identical
                    // across repeated searches and PHP worker scheduling.
                    $priority = $tentativeScore + self::heuristic($neighbor, $goal);
                    $open->insert($neighborKey, [
                        -$priority,
                        -$tentativeScore,
                        -$nextX,
                        -$nextY,
                        -$nextZ
                    ]);
                }
            }
        }

        return [];
    }

    private static function key($x, $y, $z) : string{
        return $x . ":" . $y . ":" . $z;
    }

    /**
     * Octile horizontal distance plus a vertical lower bound.
     */
    private static function heuristic(array $from, array $to) : float{
        $deltaX = abs($to[0] - $from[0]);
        $deltaZ = abs($to[2] - $from[2]);
        $minimum = min($deltaX, $deltaZ);
        $maximum = max($deltaX, $deltaZ);

        return ($maximum - $minimum) + $minimum * 1.41421356237
            + abs($to[1] - $from[1]) * 0.65;
    }

    /**
     * @return int[][]
     */
    private static function reconstructPath(array $cameFrom, array $positions, $startKey, $goalKey) : array{
        $path = [];
        $currentKey = $goalKey;

        while($currentKey !== $startKey){
            if(!isset($cameFrom[$currentKey]) or !isset($positions[$currentKey])){
                return [];
            }

            $path[] = $positions[$currentKey];
            $currentKey = $cameFrom[$currentKey];
        }

        return array_reverse($path);
    }
}
