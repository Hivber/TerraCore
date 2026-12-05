<?php
/*
 * Regression tests for the bounded voxel A* pathfinder.
 */

require_once dirname(__DIR__) . "/src/pocketmine/entity/ai/AStarPathfinder.php";

use pocketmine\entity\ai\AStarPathfinder;

$blocked = [
    "2:64:-1" => true,
    "2:64:0" => true,
    "2:64:1" => true
];

$walkable = function($x, $y, $z) use ($blocked){
    return $y === 64 and !isset($blocked[$x . ":" . $y . ":" . $z]);
};

$path = AStarPathfinder::findPath([0, 64, 0], [5, 64, 0], $walkable, 512, 12);
if(count($path) === 0 or end($path) !== [5, 64, 0]){
    throw new RuntimeException("A* did not find a path around the wall");
}

$detoured = false;
$previous = [0, 64, 0];
foreach($path as $point){
    if(!$walkable($point[0], $point[1], $point[2])){
        throw new RuntimeException("A* path crossed an obstructed voxel");
    }
    if(abs($point[0] - $previous[0]) > 1 or abs($point[2] - $previous[2]) > 1
        or abs($point[1] - $previous[1]) > 3){
        throw new RuntimeException("A* path contains an unsupported movement step");
    }
    if($point[0] === 2 and abs($point[2]) > 1){
        $detoured = true;
    }
    $previous = $point;
}
if(!$detoured){
    throw new RuntimeException("A* did not route around the blocking wall");
}

$secondPath = AStarPathfinder::findPath([0, 64, 0], [5, 64, 0], $walkable, 512, 12);
if($path !== $secondPath){
    throw new RuntimeException("A* path result is not deterministic");
}

$cornerWalkable = function($x, $y, $z){
    if($y !== 64 or $x < 0 or $x > 1 or $z < 0 or $z > 1){
        return false;
    }
    return !(($x === 1 and $z === 0) or ($x === 0 and $z === 1));
};
$cornerPath = AStarPathfinder::findPath([0, 64, 0], [1, 64, 1], $cornerWalkable, 64, 2);
if(count($cornerPath) !== 0){
    throw new RuntimeException("A* cut diagonally through a blocked corner");
}

$stepWalkable = function($x, $y, $z){
    return $z === 0 and $y === ($x >= 2 ? 65 : 64);
};
$stepPath = AStarPathfinder::findPath([0, 64, 0], [4, 65, 0], $stepWalkable, 128, 8);
if(count($stepPath) === 0 or end($stepPath) !== [4, 65, 0]){
    throw new RuntimeException("A* failed to climb a one-block step");
}

$limitedPath = AStarPathfinder::findPath([0, 64, 0], [5, 64, 0], $walkable, 1, 12);
if(count($limitedPath) !== 0){
    throw new RuntimeException("A* ignored the configured node-expansion limit");
}

$distanceLimitedPath = AStarPathfinder::findPath([0, 64, 0], [5, 64, 0], $walkable, 512, 2);
if(count($distanceLimitedPath) !== 0){
    throw new RuntimeException("A* ignored the configured horizontal search radius");
}

$navigatorSource = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/ai/MobNavigator.php");
foreach([
    '$occupancyCache = []',
    'array_key_exists($key, $occupancyCache)',
    '$state["navLastX"] = $from->x',
    '$state["navLastY"] = $from->y',
    '$state["navLastZ"] = $from->z',
    '$positionShifted = ($moveX * $moveX + $moveY * $moveY + $moveZ * $moveZ) >= 2.25',
    '$invalidated = ((isset($state["navInvalid"]) and $state["navInvalid"] === true) or $positionShifted)'
] as $required){
    if(strpos($navigatorSource, $required) === false){
        throw new RuntimeException("A* path cache stability is missing: " . $required);
    }
}

foreach([
    "public static function getNextWaypoint",
    "public static function invalidatePath",
    '"navTargetY"',
    '$verticalTargetMoved = abs($targetDeltaY) >= 1.5',
    'getChunk($x >> 4, $z >> 4, false)',
    "Block::LAVA",
    "Block::FIRE",
    "Block::CACTUS",
    "AStarPathfinder::findPath"
] as $required){
    if(strpos($navigatorSource, $required) === false){
        throw new RuntimeException("Mob navigator adapter is missing: " . $required);
    }
}

foreach([
    "public static function getWanderWaypoint",
    'self::getNextWaypoint($level, $from, $goal, $state, $maxNodes, $maxDistance)'
] as $required){
    if(strpos($navigatorSource, $required) === false){
        throw new RuntimeException("Passive mob wander navigation is missing: " . $required);
    }
}

foreach(["CowAI.php", "ChickenAI.php"] as $aiFile){
    $aiSource = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/ai/" . $aiFile);
    if(strpos($aiSource, "MobNavigator::getWanderWaypoint") === false){
        throw new RuntimeException($aiFile . " is not connected to A* wander navigation");
    }
    if(strpos($aiSource, "ifjump(") === false){
        throw new RuntimeException($aiFile . " lost its legacy movement fallback");
    }
}

foreach(["ZombieAI.php", "SkeletonAI.php", "CreeperAI.php"] as $aiFile){
    $aiSource = file_get_contents(dirname(__DIR__) . "/src/pocketmine/entity/ai/" . $aiFile);
    if(strpos($aiSource, "MobNavigator::getNextWaypoint") === false
        or strpos($aiSource, "MobNavigator::invalidatePath") === false){
        throw new RuntimeException($aiFile . " is not connected to bounded A* pursuit navigation");
    }
    if(strpos($aiSource, 'ifjump($zo->getLevel(), $pos, true)') === false){
        throw new RuntimeException($aiFile . " lost its legacy movement fallback");
    }
}

echo "Bounded voxel A* pathfinding tests passed" . PHP_EOL;
