<?php

namespace pocketmine\entity\ai{
    class AIHolderTestServer{
        private $difficulty;
        public function __construct($difficulty){ $this->difficulty = $difficulty; }
        public function getDifficulty(){ return $this->difficulty; }
    }
}

namespace{
    require __DIR__ . "/../src/pocketmine/entity/ai/AIHolder.php";

    $reflection = new ReflectionClass("pocketmine\\entity\\ai\\AIHolder");
    $holder = $reflection->newInstanceWithoutConstructor();

    $expected = [
        1 => [20 => 2, 16 => 2, 15 => 3, 11 => 3, 10 => 3, 6 => 3, 5 => 4, 1 => 4, 0 => 5],
        2 => [20 => 3, 16 => 3, 15 => 4, 11 => 4, 10 => 5, 6 => 5, 5 => 6, 1 => 6, 0 => 7],
        3 => [20 => 4, 16 => 4, 15 => 6, 11 => 6, 10 => 7, 6 => 7, 5 => 9, 1 => 9, 0 => 10]
    ];

    foreach($expected as $difficulty => $healthCases){
        $holder->server = new \pocketmine\entity\ai\AIHolderTestServer($difficulty);
        foreach($healthCases as $health => $damage){
            $actualZombie = $holder->getZombieDamage($health);
            if($actualZombie !== $damage){
                throw new RuntimeException("Zombie damage mismatch at difficulty " . $difficulty . ", health " . $health . ": expected " . $damage . ", got " . $actualZombie);
            }
            $actualSkeleton = $holder->getSkeletonDamage($health);
            if($actualSkeleton !== $damage){
                throw new RuntimeException("Skeleton damage mismatch at difficulty " . $difficulty . ", health " . $health . ": expected " . $damage . ", got " . $actualSkeleton);
            }
        }
    }

    $holder->server = new \pocketmine\entity\ai\AIHolderTestServer(0);
    if($holder->getZombieDamage(20) !== 0 or $holder->getSkeletonDamage(20) !== 0){
        throw new RuntimeException("Peaceful difficulty must disable AI attack damage");
    }

    echo "AI damage scaling tests passed\n";
}
