<?php
/*
 * Static regression checks for server-authoritative inventory transactions.
 */

$root = dirname(__DIR__);
$source = file_get_contents($root . "/src/pocketmine/inventory/SimpleTransactionGroup.php");
$executeStart = strpos($source, "public function execute()");
if($executeStart === false){
    throw new RuntimeException("SimpleTransactionGroup::execute is missing");
}
$executeSource = substr($source, $executeStart);
$eventPosition = strpos($executeSource, "callEvent($ev = new InventoryTransactionEvent($this))");
$revalidationPosition = strpos($executeSource, 'if($ev->isCancelled() or !$this->canExecute())');
$identitySnapshotPosition = strpos($executeSource, "$identityPools = [];");
$firstMutationPosition = strpos($executeSource, '$transaction->getInventory()->setItem(');

if($eventPosition === false or $revalidationPosition === false
    or $identitySnapshotPosition === false or $firstMutationPosition === false){
    throw new RuntimeException("Transaction post-event validation or mutation boundary is missing");
}
if(!($eventPosition < $revalidationPosition
    and $revalidationPosition < $identitySnapshotPosition
    and $identitySnapshotPosition < $firstMutationPosition)){
    throw new RuntimeException("Inventory transaction validation does not occur after event and before slot mutation");
}

if(strpos($executeSource, '$inventory->sendContents($this->getSource())') === false){
    throw new RuntimeException("Rejected post-event transactions do not synchronize inventory contents");
}

echo "Post-event inventory transaction revalidation tests passed" . PHP_EOL;
