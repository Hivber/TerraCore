<?php
/*
 * TerraCore Windows 10 Edition compatibility regression checks.
 * These checks validate the opt-in wiring and preserve the legacy path.
 */
$root = dirname(__DIR__);
$server = file_get_contents($root . "/src/pocketmine/Server.php");
$player = file_get_contents($root . "/src/pocketmine/Player.php");
$inventory = file_get_contents($root . "/src/pocketmine/inventory/PlayerInventory.php");
$config = file_get_contents(dirname($root) . "/experimental.yml");
$template = file_get_contents($root . "/src/pocketmine/resources/experimental.yml");

$checks = [
    "server default is disabled" => strpos($server, '"windows10-client-compatibility" => false') !== false,
    "server flag reads configuration with false fallback" => strpos($server, '"windows10-client-compatibility" => isset($flags["windows10-client-compatibility"]) ? (bool) $flags["windows10-client-compatibility"] : false') !== false,
    "server emits an experimental warning" => strpos($server, '"windows10-client-compatibility" => "实验性 Windows 10 Edition') !== false,
    "player handler is guarded by the experimental switch" => strpos($player, 'isExperimentalFeatureEnabled("windows10-client-compatibility")') !== false,
    "Genisys raw slot mapping is passed only in the opt-in branch" => strpos($player, 'setHeldItemIndex($packet->selectedSlot, false, $packet->slot)') !== false,
    "legacy packet slot normalization remains present" => strpos($player, '$packet->slot -= 9; //Get real block slot') !== false,
    "inventory API retains old one-argument calls" => strpos($inventory, 'function setHeldItemIndex($index, $sendToHolder = true, $slotMapping = null)') !== false,
    "inventory API supports Genisys slot mapping" => strpos($inventory, '$slotMapping -= $this->getHotbarSize();') !== false,
    "legacy API sends no packet when optional mapping is omitted" => strpos($inventory, 'if($slotMapping !== null){') !== false,
    "root config defaults to false" => strpos($config, 'windows10-client-compatibility: false') !== false,
    "bundled template defaults to false" => strpos($template, 'windows10-client-compatibility: false') !== false,
];

$failed = [];
foreach($checks as $name => $passed){
    echo ($passed ? "PASS " : "FAIL ") . $name . PHP_EOL;
    if(!$passed){
        $failed[] = $name;
    }
}
if(count($failed) > 0){
    fwrite(STDERR, count($failed) . " Windows 10 compatibility check(s) failed." . PHP_EOL);
    exit(1);
}
echo "Windows 10 Edition compatibility checks passed." . PHP_EOL;
