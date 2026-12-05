<?php

require __DIR__ . "/../src/pocketmine/level/format/mcregion/RegionLoader.php";
require __DIR__ . "/../src/pocketmine/utils/Binary.php";
require __DIR__ . "/../src/pocketmine/utils/ChunkException.php";

$path = tempnam(sys_get_temp_dir(), "terracore-region-compaction-");
$handle = fopen($path, "w+b");
$sectorSize = 4096;
fwrite($handle, str_repeat("\0", $sectorSize * 2));
fwrite($handle, str_repeat("A", $sectorSize)); // chunk 0, sector 2
fwrite($handle, str_repeat("B", $sectorSize)); // chunk 0, sector 3
fwrite($handle, str_repeat("X", $sectorSize)); // garbage sector 4
fwrite($handle, str_repeat("C", $sectorSize)); // chunk 1, sector 5
fflush($handle);

$reflection = new ReflectionClass("pocketmine\\level\\format\\mcregion\\RegionLoader");
$loader = $reflection->newInstanceWithoutConstructor();
$set = function($name, $value) use ($reflection, $loader){
    $property = $reflection->getProperty($name);
    $property->setAccessible(true);
    $property->setValue($loader, $value);
};
$locationTable = array_fill(0, 1024, [0, 0, 0]);
$locationTable[0] = [2, 2, time()];
$locationTable[1] = [5, 1, time()];
$set("filePointer", $handle);
$set("locationTable", $locationTable);
$set("lastSector", 5);

$method = $reflection->getMethod("cleanGarbage");
$method->setAccessible(true);
$reclaimed = $method->invoke($loader);
if($reclaimed !== 1){
    throw new RuntimeException("Expected one reclaimed sector, got " . $reclaimed);
}

$property = $reflection->getProperty("locationTable");
$property->setAccessible(true);
$actualTable = $property->getValue($loader);
if($actualTable[0][0] !== 2 or $actualTable[0][1] !== 2 or $actualTable[1][0] !== 4 or $actualTable[1][1] !== 1){
    throw new RuntimeException("Region location table was not compacted with full multi-sector allocations");
}
if(filesize($path) !== $sectorSize * 5){
    throw new RuntimeException("Region file was not truncated to the compacted sector boundary");
}

fseek($handle, $sectorSize * 2);
if(fread($handle, $sectorSize) !== str_repeat("A", $sectorSize)){
    throw new RuntimeException("First sector of multi-sector chunk was corrupted");
}
if(fread($handle, $sectorSize) !== str_repeat("B", $sectorSize)){
    throw new RuntimeException("Second sector of multi-sector chunk was corrupted");
}
if(fread($handle, $sectorSize) !== str_repeat("C", $sectorSize)){
    throw new RuntimeException("Chunk after a reclaimed gap was corrupted");
}

fclose($handle);
@unlink($path);

$shrinkPath = tempnam(sys_get_temp_dir(), "terracore-region-shrink-");
$shrinkHandle = fopen($shrinkPath, "w+b");
fwrite($shrinkHandle, str_repeat("\\0", $sectorSize * 2));
$rawChunk = str_repeat("A", 5000);
$weakCompressed = zlib_encode($rawChunk, ZLIB_ENCODING_DEFLATE, 0);
$storedChunk = \\pocketmine\\utils\\Binary::writeInt(strlen($weakCompressed) + 1) . chr(2) . $weakCompressed;
$oldSectorCount = (int) ceil(strlen($storedChunk) / $sectorSize);
if($oldSectorCount !== 2){
    throw new RuntimeException("Recompression shrink fixture must initially occupy two sectors");
}
fwrite($shrinkHandle, str_pad($storedChunk, $sectorSize * $oldSectorCount, "\\0", STR_PAD_RIGHT));
fflush($shrinkHandle);
$shrinkLoader = $reflection->newInstanceWithoutConstructor();
$shrinkTable = array_fill(0, 1024, [0, 0, 0]);
$shrinkTable[0] = [2, $oldSectorCount, time()];
$setProperty = function($object, $name, $value) use ($reflection){
    $property = $reflection->getProperty($name);
    $property->setAccessible(true);
    $property->setValue($object, $value);
};
$setProperty($shrinkLoader, "filePointer", $shrinkHandle);
$setProperty($shrinkLoader, "locationTable", $shrinkTable);
$setProperty($shrinkLoader, "lastSector", 3);
$shrinkLoader->doSlowCleanUp();
$shrinkTableProperty = $reflection->getProperty("locationTable");
$shrinkTableProperty->setAccessible(true);
$shrunkTable = $shrinkTableProperty->getValue($shrinkLoader);
if($shrunkTable[0][1] !== 1){
    throw new RuntimeException("Region allocation count was not reduced after recompression");
}
if(filesize($shrinkPath) !== $sectorSize * 3){
    throw new RuntimeException("Unused sector was not reclaimed after recompression shrink");
}
fseek($shrinkHandle, $sectorSize * 2);
$storedLength = \\pocketmine\\utils\\Binary::readInt(fread($shrinkHandle, 4));
$compressionType = ord(fread($shrinkHandle, 1));
$restoredChunk = zlib_decode(fread($shrinkHandle, $storedLength - 1));
if($compressionType !== 2 or $restoredChunk !== $rawChunk){
    throw new RuntimeException("Recompressed chunk data was not preserved");
}
fclose($shrinkHandle);
@unlink($shrinkPath);


$overlapPath = tempnam(sys_get_temp_dir(), "terracore-region-overlap-");
$overlapHandle = fopen($overlapPath, "w+b");
fwrite($overlapHandle, str_repeat("\\0", $sectorSize * 7));
$overlapLoader = $reflection->newInstanceWithoutConstructor();
$overlapTable = array_fill(0, 1024, [0, 0, 0]);
$overlapTable[0] = [5, 2, time()];
$overlapTable[1] = [6, 1, time()]; // starts inside chunk 0's allocation
$setProperty($overlapLoader, "filePointer", $overlapHandle);
$setProperty($overlapLoader, "locationTable", $overlapTable);
$setProperty($overlapLoader, "lastSector", 6);
$overlapRejected = false;
try{
    $method->invoke($overlapLoader);
}catch(\\Throwable $e){
    $overlapRejected = strpos($e->getMessage(), "Overlapping region chunk sector allocation") !== false;
}
if(!$overlapRejected){
    throw new RuntimeException("Overlapping region allocations were not rejected before compaction");
}
if(filesize($overlapPath) !== $sectorSize * 7){
    throw new RuntimeException("Overlapping region rejection modified the source file");
}
fclose($overlapHandle);
@unlink($overlapPath);

echo "McRegion multi-sector compaction tests passed\n";
