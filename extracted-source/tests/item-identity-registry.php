<?php

namespace pocketmine\item {
    class Item{
        private $id;
        private $damage;
        public function __construct($id, $damage = 0){ $this->id = $id; $this->damage = $damage; }
        public function getId(){ return $this->id; }
        public function getDamage(){ return $this->damage; }
    }
    class FixtureMagicSword extends Item{}
}

namespace {
    use pocketmine\identity\FallbackMapper;
    use pocketmine\identity\IdentityRegistry;
    use pocketmine\identity\ItemIdentity;
    use pocketmine\item\FixtureMagicSword;

    require __DIR__ . "/../src/pocketmine/identity/FallbackMapper.php";
    require __DIR__ . "/../src/pocketmine/identity/ItemIdentity.php";
    require __DIR__ . "/../src/pocketmine/identity/IdentityRegistry.php";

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
    $resolved = $registry->getItemForItem(new FixtureMagicSword(268, 0));
    if($resolved !== $identity){
        throw new RuntimeException("Server-side item class identity resolution failed");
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

    echo "Item identity registry tests passed\\n";
}
