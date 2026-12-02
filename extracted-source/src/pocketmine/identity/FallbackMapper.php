<?php

namespace pocketmine\identity;

/**
 * Collision-safe mapping between logical item identities and legacy client
 * item ID/metadata pairs. Mappings are scoped by client profile.
 */
class FallbackMapper{

    /** @var array */
    private $byIdentifier = [];
    /** @var array */
    private $byFallback = [];

    /**
     * @param string $profile Stable profile key, e.g. "pe014-vanilla".
     * @param string $identifier Namespaced logical identity.
     * @param int $fallbackId Legacy numeric item ID.
     * @param int $fallbackMeta Legacy item metadata.
     * @return void
     */
    public function register(string $profile, string $identifier, int $fallbackId, int $fallbackMeta = 0){
        if(!preg_match('~^[a-z0-9_.-]+$~', $profile) or !preg_match('~^[a-z0-9_.-]+:[a-z0-9_./-]+$~', $identifier) or $fallbackId <= 0 or $fallbackId > 65535 or $fallbackMeta < 0 or $fallbackMeta > 65535){
            throw new \InvalidArgumentException("Invalid fallback mapping");
        }
        $key = $profile . "|" . $identifier;
        $tuple = $profile . "|" . $fallbackId . ":" . $fallbackMeta;

        if(isset($this->byIdentifier[$key])){
            $current = $this->byIdentifier[$key];
            if($current["id"] !== $fallbackId or $current["meta"] !== $fallbackMeta){
                throw new \LogicException("Logical item already has a different fallback mapping: " . $identifier);
            }
            return;
        }
        if(isset($this->byFallback[$tuple]) and $this->byFallback[$tuple] !== $identifier){
            throw new \LogicException("Fallback ID/meta collision for profile " . $profile . ": " . $fallbackId . ":" . $fallbackMeta);
        }

        $this->byIdentifier[$key] = ["id" => $fallbackId, "meta" => $fallbackMeta];
        $this->byFallback[$tuple] = $identifier;
    }

    public function getFallback(string $profile, string $identifier){
        $key = $profile . "|" . $identifier;
        return isset($this->byIdentifier[$key]) ? $this->byIdentifier[$key] : null;
    }

    public function resolve(string $profile, int $fallbackId, int $fallbackMeta = 0){
        $tuple = $profile . "|" . $fallbackId . ":" . $fallbackMeta;
        return isset($this->byFallback[$tuple]) ? $this->byFallback[$tuple] : null;
    }
}
