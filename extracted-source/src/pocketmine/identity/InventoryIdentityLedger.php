<?php

namespace pocketmine\identity;

use pocketmine\item\Item;

/**
 * Server-authoritative identity index for inventory slots.
 *
 * The index is persisted with player NBT. Client-supplied NBT is never used
 * as the source of truth for an identity.
 */
class InventoryIdentityLedger{

    /** @var array<int, array> */
    private $slots = [];

    public function set(int $slot, string $identifier, int $fallbackId, int $fallbackMeta, int $count){
        if($slot < 0 or !preg_match('~^[a-z0-9_.-]+:[a-z0-9_./-]+$~', $identifier) or $fallbackId <= 0 or $fallbackId > 65535 or $fallbackMeta < 0 or $fallbackMeta > 65535 or $count <= 0){
            throw new \InvalidArgumentException("Invalid inventory identity ledger entry");
        }
        $this->slots[$slot] = [
            "identifier" => $identifier,
            "fallback_id" => $fallbackId,
            "fallback_meta" => $fallbackMeta,
            "count" => $count
        ];
    }

    public function clear(int $slot){
        unset($this->slots[$slot]);
    }

    public function get(int $slot){
        return isset($this->slots[$slot]) ? $this->slots[$slot] : null;
    }

    public function getIdentifier(int $slot){
        return isset($this->slots[$slot]) ? $this->slots[$slot]["identifier"] : null;
    }

    /**
     * Keeps an existing identity only when the item still has the exact
     * fallback type and its count did not increase. Stack merges are handled
     * by the transaction reconciler, not guessed here.
     */
    public function preserveForItem(int $slot, Item $item) : bool{
        if(!isset($this->slots[$slot]) or $item->getId() === Item::AIR){
            return false;
        }
        $entry = $this->slots[$slot];
        if($item->getId() !== $entry["fallback_id"] or (int) $item->getDamage() !== $entry["fallback_meta"] or $item->getCount() > $entry["count"]){
            return false;
        }
        $this->slots[$slot]["count"] = $item->getCount();
        return true;
    }

    /**
     * Restores entries only if the persisted slot still contains the exact
     * fallback type and count. Mismatches are discarded instead of assigning
     * an identity to an unrelated item.
     */
    public function loadArray(array $entries, array $contents){
        $this->slots = [];
        foreach($entries as $entry){
            if(!is_array($entry) or !isset($entry["slot"], $entry["identifier"], $entry["fallback_id"], $entry["fallback_meta"], $entry["count"])){
                continue;
            }
            $slot = (int) $entry["slot"];
            if(!preg_match('~^[a-z0-9_.-]+:[a-z0-9_./-]+$~', (string) $entry["identifier"]) or (int) $entry["fallback_id"] <= 0 or (int) $entry["fallback_id"] > 65535 or (int) $entry["fallback_meta"] < 0 or (int) $entry["fallback_meta"] > 65535 or (int) $entry["count"] <= 0){
                continue;
            }
            if(!isset($contents[$slot]) or !($contents[$slot] instanceof Item)){
                continue;
            }
            $item = $contents[$slot];
            if($item->getId() !== (int) $entry["fallback_id"] or (int) $item->getDamage() !== (int) $entry["fallback_meta"] or $item->getCount() !== (int) $entry["count"]){
                continue;
            }
            $this->set($slot, (string) $entry["identifier"], (int) $entry["fallback_id"], (int) $entry["fallback_meta"], (int) $entry["count"]);
        }
    }

    public function toArray() : array{
        $result = [];
        foreach($this->slots as $slot => $entry){
            $result[] = [
                "slot" => (int) $slot,
                "identifier" => $entry["identifier"],
                "fallback_id" => $entry["fallback_id"],
                "fallback_meta" => $entry["fallback_meta"],
                "count" => $entry["count"]
            ];
        }
        return $result;
    }

    public function prune(int $maxSlots){
        foreach(array_keys($this->slots) as $slot){
            if($slot < 0 or $slot >= $maxSlots){
                unset($this->slots[$slot]);
            }
        }
    }

    public function getAll() : array{
        return $this->slots;
    }
}
