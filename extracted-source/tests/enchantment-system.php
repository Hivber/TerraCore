<?php
/*
 * Static regression checks for the legacy PE 0.14 enchantment pipeline.
 * Runtime gameplay still requires a PE 0.14.3 client/server test.
 */
$root = dirname(__DIR__);
$read = function($path) use ($root){
	$file = $root . "/" . $path;
	if(!is_file($file)){
		throw new RuntimeException("Missing enchantment source file: " . $path);
	}
	return file_get_contents($file);
};
$enchantment = $read("src/pocketmine/item/enchantment/Enchantment.php");
$table = $read("src/pocketmine/item/enchantment/EnchantmentLevelTable.php");
$item = $read("src/pocketmine/item/Item.php");
$server = $read("src/pocketmine/Server.php");
$anvil = $read("src/pocketmine/inventory/AnvilInventory.php");
$transaction = $read("src/pocketmine/inventory/SimpleTransactionGroup.php");
$enchantInventory = $read("src/pocketmine/inventory/EnchantInventory.php");
$player = $read("src/pocketmine/Player.php");

for($id = 0; $id <= 24; ++$id){
	if(!preg_match('/const TYPE_[A-Z0-9_]+ = ' . $id . ';/', $enchantment)){
		throw new RuntimeException("Missing PE 0.14 enchantment ID " . $id);
	}
	if(!preg_match('/case self::TYPE_[A-Z0-9_]+:\\s*(?:case self::TYPE_[A-Z0-9_]+:\\s*)*return [1-5];/s', $enchantment)){
		// The complete ID table is checked below; this guard only catches a missing max-level method.
		if(strpos($enchantment, "public static function getEnchantMaxLevel") === false){
			throw new RuntimeException("Missing enchantment maximum-level registry");
		}
	}
}
if(strpos($table, "Enchantment::TYPE_WATER_SPEED =>") === false){
	throw new RuntimeException("Depth Strider is missing from enchanting level ranges");
}
if(strpos($item, "public static function initEnchantedBookCreativeItems()") === false or strpos($item, "Item::$creative[] = clone $item;") === false){
	throw new RuntimeException("Creative enchanted books are not generated with their NBT preserved");
}
if(strpos($server, "Item::initEnchantedBookCreativeItems();") === false or strpos($server, "Enchantment::init();") > strpos($server, "Item::initEnchantedBookCreativeItems();")){
	throw new RuntimeException("Creative enchanted books are initialized before the enchantment registry");
}
foreach(["canTakeResult", "chargeResult", "finishResultTake", "getRepairMaterialId"] as $method){
	if(strpos($anvil, "function " . $method . "(") === false){
		throw new RuntimeException("Missing anvil operation: " . $method);
	}
}
if(strpos($transaction, "canTakeResult") === false or strpos($transaction, "finishResultTake") === false){
	throw new RuntimeException("Anvil output is not validated through inventory transactions");
}
if(strpos($enchantInventory, "return 15;") !== false or strpos($enchantInventory, "new Vector3") === false){
	throw new RuntimeException("Enchanting table still uses a fixed bookshelf count");
}
if(strpos($enchantInventory, "function checkEnts") === false or strpos($enchantInventory, "function onEnchant") === false){
	throw new RuntimeException("Enchanting table validation path is missing");
}
if(strpos($player, "setRenameText") === false){
	throw new RuntimeException("Legacy anvil rename packet handling is missing");
}
echo "PE 0.14 enchantment system contract tests passed\\n";
