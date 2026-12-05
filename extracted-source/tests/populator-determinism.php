<?php

$flowerSource = file_get_contents(__DIR__ . "/../src/pocketmine/level/generator/populator/Flower.php");
$netherLavaSource = file_get_contents(__DIR__ . "/../src/pocketmine/level/generator/populator/NetherLava.php");
if(strpos($flowerSource, "mt_rand(") !== false or strpos($netherLavaSource, "mt_rand(") !== false){
    throw new RuntimeException("A terrain populator still uses process-global mt_rand instead of its chunk Random instance");
}
require __DIR__ . "/../src/pocketmine/utils/Random.php";
$first = new \pocketmine\utils\Random(0x3d71a9b5);
$second = new \pocketmine\utils\Random(0x3d71a9b5);
for($i = 0; $i < 256; ++$i){
    if($first->nextBoundedInt(101) !== $second->nextBoundedInt(101)){
        throw new RuntimeException("Seeded populator random streams are not reproducible");
    }
}
echo "Terrain populator deterministic RNG tests passed\n";
