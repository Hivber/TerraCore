<?php

require __DIR__ . "/../src/pocketmine/level/format/mcregion/RegionLoader.php";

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
echo "McRegion multi-sector compaction tests passed\n";
