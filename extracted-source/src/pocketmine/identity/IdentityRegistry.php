<?php

namespace pocketmine\identity;

use pocketmine\item\Item;

/**
 * Server-authoritative registry for custom logical item identities.
 *
 * This first-stage registry deliberately does not alter packet encoding or
 * trust client-supplied NBT. Network projection is integrated separately
 * after the PE 0.14 inventory and packet paths have been audited.
 */
class IdentityRegistry{

    /** @var ItemIdentity[] */
    private $items = [];
    /** @var FallbackMapper */
    private $fallbackMapper;

    public function __construct(FallbackMapper $fallbackMapper = null){
        $this->fallbackMapper = $fallbackMapper === null ? new FallbackMapper() : $fallbackMapper;
    }

    public function registerItem(ItemIdentity $identity, string $profile = "pe014-vanilla"){
        $identifier = $identity->getIdentifier();
        if(isset($this->items[$identifier])){
            throw new \LogicException("Duplicate logical item identity: " . $identifier);
        }

        $this->fallbackMapper->register(
            $profile,
            $identifier,
            $identity->getFallbackId(),
            $identity->getFallbackMeta()
        );
        $this->items[$identifier] = $identity;
    }

    public function getItem(string $identifier){
        return isset($this->items[$identifier]) ? $this->items[$identifier] : null;
    }

    /** Rehydrates a validated fallback item into its registered server-side PHP item class. */
    public function restoreItem(Item $fallbackItem, string $identifier) : Item{
        $identity = $this->getItem($identifier);
        if($identity === null or $fallbackItem->getId() !== $identity->getFallbackId() or (int) $fallbackItem->getDamage() !== $identity->getFallbackMeta()){
            return $fallbackItem;
        }
        $item = $identity->createItem($fallbackItem);
        return $item instanceof Item ? $item : $fallbackItem;
    }

    /** Creates a registered custom item using its declared PE 0.14 fallback representation. */
    public function createItem(string $identifier, int $count = 1){
        $identity = $this->getItem($identifier);
        if($identity === null or $count <= 0){
            return null;
        }
        $fallback = Item::get($identity->getFallbackId(), $identity->getFallbackMeta(), $count);
        return $identity->createItem($fallback);
    }

    /**
     * Resolves a server-created Item object to its registered logical identity.
     * This is based on the server-side PHP class and fallback tuple, never on
     * a client-supplied NBT marker.
     */
    public function getItemForItem(\pocketmine\item\Item $item){
        foreach($this->items as $identity){
            $class = $identity->getItemClass();
            if(is_a($item, $class) and $item->getId() === $identity->getFallbackId() and (int) $item->getDamage() === $identity->getFallbackMeta()){
                return $identity;
            }
        }
        return null;
    }

    public function getFallbackMapper() : FallbackMapper{
        return $this->fallbackMapper;
    }

    public function getItems() : array{
        return $this->items;
    }
}
