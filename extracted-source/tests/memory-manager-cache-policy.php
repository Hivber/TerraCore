<?php

require __DIR__ . "/../src/pocketmine/MemoryManager.php";

$reflection = new ReflectionClass("pocketmine\\MemoryManager");
$manager = $reflection->newInstanceWithoutConstructor();

$set = function($name, $value) use ($reflection, $manager){
    $property = $reflection->getProperty($name);
    $property->setAccessible(true);
    $property->setValue($manager, $value);
};

$set("chunkCache", true); // disable-chunk-cache: true
$set("lowMemory", false);
$set("chunkTrigger", true);
if($manager->canUseChunkCache()){
    throw new RuntimeException("disable-chunk-cache=true must disable cache outside low-memory mode");
}

$set("chunkCache", false);
if(!$manager->canUseChunkCache()){
    throw new RuntimeException("Cache should be available when not disabled and memory is healthy");
}

$set("lowMemory", true);
if($manager->canUseChunkCache()){
    throw new RuntimeException("Low-memory policy must disable cache when chunkTrigger=true");
}

$set("chunkTrigger", false);
if(!$manager->canUseChunkCache()){
    throw new RuntimeException("Cache should remain available when low-memory cache trigger is disabled");
}

echo "Memory manager cache policy tests passed\n";
