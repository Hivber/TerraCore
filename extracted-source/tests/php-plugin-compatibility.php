<?php

use pocketmine\plugin\PhpPluginCompatibility;

require __DIR__ . "/../vendor/autoload.php";
require __DIR__ . "/../src/pocketmine/plugin/PhpPluginCompatibility.php";

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "terracore-php-compat-" . getmypid();
$archive = $root . ".phar";
$cache = $root . "-cache";
@unlink($archive);
$phar = new Phar($archive);
$phar->startBuffering();
$phar->addFromString("plugin.yml", "name: CompatFixture\nmain: Fixture\Main\nversion: 1.0.0\napi: [1.0.0]\n");
$phar->addFromString("src/Main.php", "<?php\nnamespace Fixture;\nclass Main { public function run(\$value){ \$value ??= 7; return \$value; } }\n");
$phar->stopBuffering();
unset($phar);

$originalHash = hash_file("sha256", $archive);
$converted = PhpPluginCompatibility::prepare($archive, $cache);
$source = file_get_contents($converted . DIRECTORY_SEPARATOR . "src" . DIRECTORY_SEPARATOR . "Main.php");
if(strpos($source, "??=") !== false){
    throw new RuntimeException("Null-coalescing assignment was not converted");
}
token_get_all($source, TOKEN_PARSE);
if(hash_file("sha256", $archive) !== $originalHash){
    throw new RuntimeException("Original plugin PHAR was modified");
}
if(PhpPluginCompatibility::prepare($archive, $cache) !== $converted){
    throw new RuntimeException("Compatibility cache was not reused");
}

$badArchive = $root . "-unsupported.phar";
$bad = new Phar($badArchive);
$bad->startBuffering();
$bad->addFromString("plugin.yml", "name: UnsupportedFixture\nmain: Fixture\Bad\nversion: 1.0.0\napi: [1.0.0]\n");
$bad->addFromString("src/Bad.php", "<?php namespace Fixture; class Bad { public function run(\$x){ return match(\$x){ 1 => 2, default => 3 }; } }");
$bad->stopBuffering();
unset($bad);
$rejected = false;
try{
    PhpPluginCompatibility::prepare($badArchive, $cache);
}catch(Throwable $e){
    $rejected = strpos($e->getMessage(), "PHP compatibility rejected") !== false;
}
if(!$rejected){
    throw new RuntimeException("Unsupported PHP syntax was not rejected");
}
$badKey = hash("sha256", hash_file("sha256", $badArchive) . "|" . PHP_VERSION_ID . "|4.19.5|1");
if(is_dir($cache . DIRECTORY_SEPARATOR . $badKey)
    or is_dir($cache . DIRECTORY_SEPARATOR . "." . $badKey . ".tmp-" . getmypid())){
    throw new RuntimeException("Failed compatibility preparation left a partial cache directory");
}
$versionArchive = $root . "-version.phar";
$version = new Phar($versionArchive);
$version->startBuffering();
$version->addFromString("plugin.yml", "name: VersionedFixture\nmain: Fixture\\Versioned\nversion: 1.0.0\napi: [1.0.0]\n");
$version->addFromString("composer.json", '{"require":{"php":"^8.0"}}');
$version->addFromString("src/Versioned.php", "<?php namespace Fixture; class Versioned {}");
$version->stopBuffering();
unset($version);
$versionProbe = new Phar($versionArchive);
if(!$versionProbe->offsetExists("composer.json")){
    throw new RuntimeException("Regression fixture does not expose composer.json through Phar::offsetExists");
}
$runtimePhpVersion = PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION . "." . PHP_RELEASE_VERSION;
if(\Composer\Semver\Semver::satisfies($runtimePhpVersion, "^8.0")){
    throw new RuntimeException("CI runtime unexpectedly satisfies the PHP ^8.0 fixture requirement: " . PHP_VERSION);
}
unset($versionProbe);
$versionRejected = false;
try{
    PhpPluginCompatibility::prepare($versionArchive, $cache);
}catch(Throwable $e){
    $versionRejected = strpos($e->getMessage(), "requires PHP") !== false;
}
if(!$versionRejected){
    throw new RuntimeException("An unsatisfied declared PHP version requirement was not rejected");
}


$outside = $root . "-outside";
@mkdir($outside, 0755, true);
$sentinel = $outside . DIRECTORY_SEPARATOR . "keep.txt";
file_put_contents($sentinel, "outside cache must remain untouched");
$symlinkCache = $root . "-symlink-cache";
@mkdir($symlinkCache, 0755, true);
$cacheKey = hash("sha256", hash_file("sha256", $archive) . "|" . PHP_VERSION_ID . "|4.19.5|1");
$symlinkTarget = $symlinkCache . DIRECTORY_SEPARATOR . $cacheKey;
if(!symlink($outside, $symlinkTarget)){
    throw new RuntimeException("Unable to create symlink cache regression fixture");
}
$symlinkPrepared = PhpPluginCompatibility::prepare($archive, $symlinkCache);
if(is_link($symlinkTarget) or !is_dir($symlinkTarget) or !is_file($symlinkPrepared . DIRECTORY_SEPARATOR . ".terracore-compat")){
    throw new RuntimeException("Compatibility cache did not safely replace a symlink target");
}
if(!is_file($sentinel) or file_get_contents($sentinel) !== "outside cache must remain untouched"){
    throw new RuntimeException("Compatibility cache cleanup traversed a symlink and modified an external directory");
}

echo "PHP plugin compatibility tests passed\n";
