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

$typesById = [];
preg_match_all('/const (TYPE_[A-Z0-9_]+) = ([0-9]+);/', $enchantment, $typeMatches, PREG_SET_ORDER);
foreach($typeMatches as $match){
	$id = (int) $match[2];
	if($id >= 0 and $id <= 24){ $typesById[$id] = $match[1]; }
}
$weightStart = strpos($enchantment, 'public static function getEnchantWeight');
$maxStart = strpos($enchantment, 'public static function getEnchantMaxLevel');
$weightMethod = substr($enchantment, $weightStart, $maxStart - $weightStart);
$maxMethod = substr($enchantment, $maxStart);
for($id = 0; $id <= 24; ++$id){
	if(!isset($typesById[$id])){ throw new RuntimeException('Missing PE 0.14 enchantment ID ' . $id); }
	$type = $typesById[$id];
	if(strpos($weightMethod, 'case self::' . $type . ':') === false){ throw new RuntimeException('Missing selection weight for ' . $type); }
	if(strpos($maxMethod, 'case self::' . $type . ':') === false){ throw new RuntimeException('Missing max level for ' . $type); }
	if(strpos($table, 'Enchantment::' . $type . ' =>') === false){ throw new RuntimeException('Missing enchanting level range for ' . $type); }
}
$maxLevels = [];
$pendingTypes = [];
foreach(explode("\n", $maxMethod) as $line){
	if(preg_match('/case self::(TYPE_[A-Z0-9_]+):/', $line, $caseMatch)){ $pendingTypes[] = $caseMatch[1]; }
	if(preg_match('/return ([0-9]+);/', $line, $returnMatch)){
		foreach($pendingTypes as $type){ $maxLevels[$type] = (int) $returnMatch[1]; }
		$pendingTypes = [];
	}
}
if(count($maxLevels) !== 25 or array_sum($maxLevels) !== 79){
	throw new RuntimeException('Creative enchanted-book list should contain all 79 legal PE 0.14 enchantment-level variants');
}
$slotValues = [];
foreach(['SLOT_AXE', 'SLOT_PICKAXE', 'SLOT_SHOVEL', 'SLOT_FISHING_ROD', 'SLOT_CARROT_STICK'] as $slotName){
	if(!preg_match('/const ' . $slotName . ' = 0b([01]+);/', $enchantment, $slotMatch)){ throw new RuntimeException('Missing enchantment slot ' . $slotName); }
	$slotValues[$slotName] = bindec($slotMatch[1]);
}
if(count(array_unique($slotValues)) !== count($slotValues)){ throw new RuntimeException('Tool and fishing enchantment slot masks overlap'); }
if(strpos($table, "Enchantment::TYPE_WATER_SPEED =>") === false){
	throw new RuntimeException("Depth Strider is missing from enchanting level ranges");
}
if(strpos($item, "public static function initEnchantedBookCreativeItems()") === false or strpos($item, 'Item::$creative[] = clone $item;') === false){
	throw new RuntimeException("Creative enchanted books are not generated with their NBT preserved");
}
if(strpos($item, 'for($id = Enchantment::TYPE_ARMOR_PROTECTION; $id <= Enchantment::TYPE_FISHING_LURE; ++$id)') === false or strpos($item, 'for($level = 1; $level <= $maxLevel; ++$level)') === false or strpos($item, '$book->addEnchantment($stored);') === false){
	throw new RuntimeException('The creative inventory does not generate each enchantment at every legal level');
}
if(strpos($server, "Item::initEnchantedBookCreativeItems();") === false or strpos($server, "Enchantment::init();") > strpos($server, "Item::initEnchantedBookCreativeItems();")){
	throw new RuntimeException("Creative enchanted books are initialized before the enchantment registry");
}
foreach(["canTakeResult", "chargeResult", "finishResultTake", "getRepairMaterialId"] as $method){
	if(strpos($anvil, "function " . $method . "(") === false){
		throw new RuntimeException("Missing anvil operation: " . $method);
	}
}
if(strpos($anvil, 'RepairCost') === false or strpos($anvil, 'chargeResult') === false){
	throw new RuntimeException('Anvil prior-work cost or experience payment is missing');
}
if(strpos($enchantInventory, '$remainingBooks') === false or strpos($enchantInventory, '$signX') === false){
	throw new RuntimeException('Enchanting a book stack may lose remaining books or miss corner bookshelves');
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
if(strpos($read('src/pocketmine/item/EnchantedBook.php'), 'return 1;') === false){
	throw new RuntimeException('Enchanted books must be non-stackable');
}
if(strpos($player, 'TYPE_BOW_INFINITY') === false or strpos($player, 'TYPE_BOW_POWER') === false or strpos($player, 'TYPE_BOW_FLAME') === false){
	throw new RuntimeException('Bow enchantment effects are missing');
}
if(strpos($player, 'TYPE_WEAPON_SMITE') === false or strpos($player, 'TYPE_WEAPON_ARTHROPODS') === false){
	throw new RuntimeException('Sword damage enchantment effects are missing');
}
$living = $read('src/pocketmine/entity/Living.php');
if(strpos($read('src/pocketmine/event/entity/EntityDamageEvent.php'), 'MODIFIER_PROTECTION') === false or strpos($living, 'TYPE_ARMOR_THORNS') === false or strpos($living, 'TYPE_WATER_BREATHING') === false){
	throw new RuntimeException('Armor enchantment effects are missing');
}
$levelSource = $read('src/pocketmine/level/Level.php');
if(strpos($levelSource, 'TYPE_MINING_FORTUNE') === false or strpos($levelSource, 'TYPE_MINING_SILK_TOUCH') === false){
	throw new RuntimeException('Fortune or Silk Touch block drops are missing');
}
$fishing = $read('src/pocketmine/entity/FishingHook.php');
if(strpos($fishing, 'TYPE_FISHING_FORTUNE') === false or strpos($fishing, 'TYPE_FISHING_LURE') === false or strpos($fishing, 'createFishingTreasureBook') === false){
	throw new RuntimeException('Luck of the Sea, Lure or fishing enchanted-book loot is missing');
}
if(strpos($item, 'new ListTag("ench", $normalized)') === false or strpos($item, 'foreach($tag as $entry){ return true; }') === false){
	throw new RuntimeException('Enchantment NBT lists are not normalized and validated');
}
if(strpos($read('src/pocketmine/item/FishingRod.php'), 'return 65;') === false or strpos($player, 'reelLine()') === false){
	throw new RuntimeException('Legacy fishing rod durability or reel handling is missing');
}
if(strpos($living, 'TYPE_WEAPON_LOOTING') === false){
	throw new RuntimeException('Looting mob drops are missing');
}
echo "PE 0.14 enchantment system contract tests passed\\n";
