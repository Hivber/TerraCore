<?php
/*
 * Static regression checks for nearest-requester-first chunk scheduling.
 */

$root = dirname(__DIR__);
$levelSource = file_get_contents($root . "/src/pocketmine/level/Level.php");

foreach([
    "private function getChunkRequestPriority",
    "Level::getXZ($index, $chunkX, $chunkZ)",
    "($chunkX << 4) + 8",
    "($chunkZ << 4) + 8",
    '$player instanceof Player',
    '$player->isConnected()',
    '$player->getX() - $centerX',
    '$player->getZ() - $centerZ',
    "usort($requests",
    '$this->getChunkRequestPriority($index, $players)',
    '$this->provider->requestChunkTask($x, $z)'
] as $required){
    if(strpos($levelSource, $required) === false){
        throw new RuntimeException("Chunk request priority implementation is missing: " . $required);
    }
}

$sortPosition = strpos($levelSource, "usort($requests");
$submitPosition = strpos($levelSource, '$this->provider->requestChunkTask($x, $z)');
if($sortPosition === false or $submitPosition === false or $sortPosition >= $submitPosition){
    throw new RuntimeException("Chunk requests are submitted before distance priority sorting");
}

echo "Nearest-player chunk request priority tests passed" . PHP_EOL;
