<?php

namespace pocketmine\item {
    class Item{
        const AIR = 0;
        private $id;
        private $damage;
        private $count;
        private $tags = "";
        public function __construct($id, $damage = 0, $count = 1){ $this->id = $id; $this->damage = $damage; $this->count = $count; }
        public static function get($id, $damage = 0, $count = 1){ return new self($id, $damage, $count); }
        public function getId(){ return $this->id; }
        public function getDamage(){ return $this->damage; }
        public function setDamage($damage){ $this->damage = $damage; return $this; }
        public function getCount(){ return $this->count; }
        public function setCount($count){ $this->count = $count; return $this; }
        public function getCompoundTag(){ return $this->tags; }
        public function setCompoundTag($tags){ $this->tags = $tags; return $this; }
    }
    class FixtureMagicSword extends Item{
        public function __construct($meta = 0, $count = 1){ parent::__construct(268, $meta, $count); }
    }
}

namespace {
    use pocketmine\identity\FallbackMapper;
    use pocketmine\identity\IdentityRegistry;
    use pocketmine\identity\ItemIdentity;
    use pocketmine\item\FixtureMagicSword;

    require __DIR__ . "/../src/pocketmine/identity/FallbackMapper.php";
    require __DIR__ . "/../src/pocketmine/identity/ItemIdentity.php";
    require __DIR__ . "/../src/pocketmine/identity/IdentityRegistry.php";
    require __DIR__ . "/../src/pocketmine/identity/InventoryIdentityLedger.php";

    $mapper = new FallbackMapper();
    $mapper->register("pe014-vanilla", "example:magic_sword", 268, 0);
    $mapping = $mapper->getFallback("pe014-vanilla", "example:magic_sword");
    if($mapping === null or $mapping["id"] !== 268 or $mapping["meta"] !== 0){
        throw new RuntimeException("Fallback mapping lookup failed");
    }
    if($mapper->resolve("pe014-vanilla", 268, 0) !== "example:magic_sword"){
        throw new RuntimeException("Fallback reverse lookup failed");
    }
    $collisionRejected = false;
    try{
        $mapper->register("pe014-vanilla", "example:other_sword", 268, 0);
    }catch(LogicException $e){
        $collisionRejected = true;
    }
    if(!$collisionRejected){
        throw new RuntimeException("Fallback tuple collision was not rejected");
    }

    $registry = new IdentityRegistry();
    $identity = new ItemIdentity("example:magic_sword", FixtureMagicSword::class, 268, 0, ["damage" => 12]);
    $registry->registerItem($identity);
    if($registry->getItem("example:magic_sword") !== $identity){
        throw new RuntimeException("Identity registry lookup failed");
    }
    $registeredFallback = $registry->getFallbackMapper()->getFallback("pe014-vanilla", "example:magic_sword");
    if($registeredFallback === null or $registeredFallback["id"] !== 268){
        throw new RuntimeException("Registry did not publish the fallback mapping");
    }
    $resolved = $registry->getItemForItem(new FixtureMagicSword(0, 1));
    if($resolved !== $identity){
        throw new RuntimeException("Server-side item class identity resolution failed");
    }
    $rehydrated = $registry->restoreItem(new \pocketmine\item\Item(268, 0, 2), "example:magic_sword");
    if(!($rehydrated instanceof FixtureMagicSword) or $rehydrated->getCount() !== 2){
        throw new RuntimeException("Logical identity did not restore the registered PHP item class");
    }
    $wrongIdFallback = new \\pocketmine\\item\\Item(269, 0, 1);
    if($registry->restoreItem($wrongIdFallback, "example:magic_sword") !== $wrongIdFallback){
        throw new RuntimeException("Identity restore accepted a mismatched fallback item ID");
    }
    $wrongMetaFallback = new \\pocketmine\\item\\Item(268, 1, 1);
    if($registry->restoreItem($wrongMetaFallback, "example:magic_sword") !== $wrongMetaFallback){
        throw new RuntimeException("Identity restore accepted a mismatched fallback item meta");
    }
    $created = $registry->createItem("example:magic_sword", 3);
    if(!($created instanceof FixtureMagicSword) or $created->getCount() !== 3){
        throw new RuntimeException("Registry factory did not create the registered custom item class");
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
        new ItemIdentity("MagicSword", FixtureMagicSword::class, 268, 0);
    }catch(InvalidArgumentException $e){
        $invalidRejected = true;
    }
    if(!$invalidRejected){
        throw new RuntimeException("Invalid namespaced identity was not rejected");
    }
    $airFallbackRejected = false;
    try{ new ItemIdentity("example:air_item", FixtureMagicSword::class, 0, 0); }
    catch(InvalidArgumentException $e){ $airFallbackRejected = true; }
    if(!$airFallbackRejected){ throw new RuntimeException("Air fallback ID was not rejected"); }

    $ledger = new \pocketmine\identity\InventoryIdentityLedger();
    $ledger->set(1, "example:magic_sword", 268, 0, 2);
    if(!$ledger->preserveForItem(1, new FixtureMagicSword(0, 1)) or $ledger->get(1)["count"] !== 1){
        throw new RuntimeException("Identity ledger did not preserve a valid stack reduction");
    }
    if($ledger->preserveForItem(1, new FixtureMagicSword(0, 2))){
        throw new RuntimeException("Identity ledger accepted an unverified stack increase");
    }
    $restoredLedger = new \pocketmine\identity\InventoryIdentityLedger();
    $restoredLedger->loadArray([
        ["slot" => 1, "identifier" => "example:magic_sword", "fallback_id" => 268, "fallback_meta" => 0, "count" => 1],
        ["slot" => 2, "identifier" => "example:bad", "fallback_id" => 0, "fallback_meta" => 0, "count" => 1]
    ], [1 => new \pocketmine\item\Item(268, 0, 1), 2 => new \pocketmine\item\Item(0, 0, 1)]);
    if($restoredLedger->getIdentifier(1) !== "example:magic_sword" or $restoredLedger->get(2) !== null){
        throw new RuntimeException("Identity ledger restore did not reject invalid persisted entries");
    }

    echo "Item identity registry tests passed\\n";
}
