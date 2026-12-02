<?php

use pocketmine\identity\FallbackMapper;
use pocketmine\identity\IdentityRegistry;
use pocketmine\identity\ItemIdentity;
use pocketmine\item\Item;

require __DIR__ . "/../vendor/autoload.php";

$mapper = new FallbackMapper();
$mapper->register("pe014-vanilla", "example:magic_sword", Item::WOODEN_SWORD, 0);
$mapping = $mapper->getFallback("pe014-vanilla", "example:magic_sword");
if($mapping === null or $mapping["id"] !== Item::WOODEN_SWORD or $mapping["meta"] !== 0){
    throw new RuntimeException("Fallback mapping lookup failed");
}
if($mapper->resolve("pe014-vanilla", Item::WOODEN_SWORD, 0) !== "example:magic_sword"){
    throw new RuntimeException("Fallback reverse lookup failed");
}
$collisionRejected = false;
try{
    $mapper->register("pe014-vanilla", "example:other_sword", Item::WOODEN_SWORD, 0);
}catch(LogicException $e){
    $collisionRejected = true;
}
if(!$collisionRejected){
    throw new RuntimeException("Fallback tuple collision was not rejected");
}
$registry = new IdentityRegistry();
$identity = new ItemIdentity("example:magic_sword", Item::class, Item::WOODEN_SWORD, 0, ["damage" => 12]);
$registry->registerItem($identity);
if($registry->getItem("example:magic_sword") !== $identity){
    throw new RuntimeException("Identity registry lookup failed");
}
$registeredFallback = $registry->getFallbackMapper()->getFallback("pe014-vanilla", "example:magic_sword");
if($registeredFallback === null or $registeredFallback["id"] !== Item::WOODEN_SWORD){
    throw new RuntimeException("Registry did not publish the fallback mapping");
}
$duplicateRejected = false;
try{
    $registry->registerItem($identity);
}catch(LogicException $e){
    $duplicateRejected = true;
}
if(!$duplicateRejected){
    throw new RuntimeException("Duplicate logical identity was not rejected");
}
$invalidRejected = false;
try{
    new ItemIdentity("MagicSword", Item::class, Item::WOODEN_SWORD, 0);
}catch(InvalidArgumentException $e){
    $invalidRejected = true;
}
if(!$invalidRejected){
    throw new RuntimeException("Invalid namespaced identity was not rejected");
}
echo "Item identity registry tests passed\n";
