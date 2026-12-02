<?php

namespace pocketmine\identity;

/**
 * Immutable server-side identity for a custom item.
 *
 * The fallback numeric ID is a client projection only. It is never the
 * authoritative identity of this item.
 */
class ItemIdentity{

    /** @var string */
    private $identifier;
    /** @var string */
    private $itemClass;
    /** @var int */
    private $fallbackId;
    /** @var int */
    private $fallbackMeta;
    /** @var array */
    private $properties;

    public function __construct(string $identifier, string $itemClass, int $fallbackId, int $fallbackMeta = 0, array $properties = []){
        if(!preg_match('/^[a-z0-9_.-]+:[a-z0-9_./-]+$/', $identifier)){
            throw new \InvalidArgumentException("Invalid namespaced item identifier: " . $identifier);
        }
        if($itemClass === "" or !class_exists($itemClass) or !is_a($itemClass, \\pocketmine\\item\\Item::class, true)){
            throw new \InvalidArgumentException("Item class must exist and extend pocketmine\\item\\Item: " . $itemClass);
        }
        if($fallbackId < 0 or $fallbackMeta < 0){
            throw new \InvalidArgumentException("Fallback item ID and metadata must be non-negative");
        }
        $this->identifier = $identifier;
        $this->itemClass = $itemClass;
        $this->fallbackId = $fallbackId;
        $this->fallbackMeta = $fallbackMeta;
        $this->properties = $properties;
    }

    public function getIdentifier() : string{
        return $this->identifier;
    }

    public function getItemClass() : string{
        return $this->itemClass;
    }

    public function getFallbackId() : int{
        return $this->fallbackId;
    }

    public function getFallbackMeta() : int{
        return $this->fallbackMeta;
    }

    public function getProperties() : array{
        return $this->properties;
    }
}
