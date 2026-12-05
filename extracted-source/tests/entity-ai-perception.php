<?php
/*
 * Static regression checks for bounded, occlusion-aware target selection.
 */

$root = dirname(__DIR__);
$holderSource = file_get_contents($root . "/src/pocketmine/entity/ai/AIHolder.php");

foreach([
    'public function hasLineOfSight(Entity $observer, Player $target) : bool',
    '$observer->getLevel() !== $target->getLevel()',
    'if($distance > 48.0)',
    'ceil($distance * 2.0)',
    'if($steps > 96)',
    '$level->getBlock($sample)',
    '$block->isTransparent()',
    '$block->canPassThrough()'
] as $required){
    if(strpos($holderSource, $required) === false){
        throw new RuntimeException("Bounded mob line-of-sight check is missing: " . $required);
    }
}

foreach(["ZombieAI.php", "SkeletonAI.php", "CreeperAI.php"] as $aiFile){
    $aiSource = file_get_contents($root . "/src/pocketmine/entity/ai/" . $aiFile);
    if(strpos($aiSource, '$this->AIHolder->hasLineOfSight($zo, $p)') === false){
        throw new RuntimeException($aiFile . " does not use line-of-sight perception");
    }
    if(strpos($aiSource, '$nearestHatred') === false
        or strpos($aiSource, '$visibleHatred instanceof Player ? $visibleHatred : $nearestHatred') === false){
        throw new RuntimeException($aiFile . " lost the legacy nearest-target fallback");
    }
}

echo "Occlusion-aware hostile mob perception tests passed" . PHP_EOL;
