# TerraCore 0.14X Server Mod and Plugin Architecture

Status: the first Server Mod Loader implementation is present on the development branch. It supports directory and PHAR packages, JSON manifests, namespaced IDs, API compatibility checks, hard/soft dependency ordering, lifecycle callbacks, Mod data directories, and namespaced service registration. It remains experimental and requires CI plus runtime validation before production use. Client-side Mods and client Mod loading are explicitly out of scope.

## 1. Server extension layers

### Server Mods
Run inside the TerraCore server process with trusted, kernel-level access. They are intended for low-level extension points: protocol handling, identity registries, block/item/entity registration internals, world storage integration, generator internals, and compatibility adapters. A Server Mod is arbitrary PHP code, not a sandbox. Only install trusted packages.

### PHP Plugins
Use the existing Genisys/PocketMine plugin API, preserving legacy plugin compatibility. Plugins own gameplay rules, commands, permissions, player-facing features, economy, events, and persistence through supported APIs. Plugins should consume documented Mod services rather than directly rewriting packet encoders or kernel data structures.

### Client compatibility
Players use an unmodified PE 0.14.x client. No client Mod Loader, client-side installation, capability handshake, or client Mod distribution is required or planned in this architecture. New server-side content must use a network representation the stock client understands. If a feature requires a new client renderer or protocol extension, it is not available to an unmodified client and must not be advertised as such.

## 2. Authority and dependency direction

- Server state is authoritative.
- Server Mods may expose namespaced services through `ServerModManager` for PHP Plugins and other Mods.
- PHP Plugins may call documented public services; they do not receive implicit kernel privileges.
- Client input and client-supplied metadata are untrusted.
- Server Mod code is trusted and executes with the PHP process privileges; the loader does not provide isolation.

## 3. Logical identity versus client representation

Every custom content object has a stable namespaced logical identifier, for example `example:magic_sword`. This identifier is the server-side identity and must never be replaced by a vanilla numeric ID.

Because the stock PE 0.14 client cannot load arbitrary server-side models or textures, custom content that must be visible to ordinary players needs a carefully validated vanilla fallback representation. The fallback is a network/display compatibility value only; it is not a database key, permission identity, crafting identity, or proof of client ownership. If no safe representation exists, the feature must be rejected for that client rather than silently corrupting server state.

## 3.1 Server Mod package format

The loader scans the server data directory `mods/` when `experimental.mods: true`:

- Directory package: `mods/<folder>/mod.json` and its declared entry file.
- PHAR package: `mods/<name>.phar` with `mod.json` at the PHAR root.

Example manifest:

```json
{
  "id": "example:sample",
  "name": "Sample Server Mod",
  "version": "1.0.0",
  "api": "1.0.0",
  "main": "example\\sample\\Main",
  "entry": "src/Main.php",
  "depend": [],
  "softdepend": [],
  "description": "Example server-side Mod",
  "authors": ["Example"]
}
```

The main class must implement `pocketmine\\mod\\ServerMod` and provide `onLoad(Server $server)`, `onEnable(Server $server)`, and `onDisable(Server $server)`. The loader validates required fields, namespaced IDs, entry paths, API compatibility, duplicate IDs, dependencies, and dependency cycles. It loads every Mod before enabling any Mod, then enables in dependency order. Shutdown disables Mods in reverse order.

The current loader API version is `1.0.0`. Mod data is stored separately under `mod-data/<mod-id>/`, so package contents are never mixed with writable runtime data. Services are registered with unique namespaced IDs and explicit semantic API versions through `$server->getServerModManager()->registerService($ownerModId, $serviceId, $apiVersion, $service)` and retrieved with `getService($serviceId, $apiVersion)`. Exact version matching is required; the loader never silently substitutes an incompatible service API. Services owned by a Mod are removed after that Mod is disabled.

Any discovered Mod with an invalid manifest, missing hard dependency, dependency cycle, incompatible API, entry/load failure, or enable failure aborts startup. The loader is experimental and does not sandbox code.

## 4. Item identity and security

The server must retain the logical identity and authoritative properties for each custom item through inventory moves, container operations, drops, pickups, death, crafting, trading, saving, and restart.

NBT or a custom marker may be used as a transport hint only when the exact PE 0.14 packet path preserves it. It is not trusted when returned by a client. On inbound actions, the server resolves the item against its own authoritative inventory/state and validates the expected slot, stack, count, and identity.

If the protocol cannot carry a reliable marker, the implementation must use a server-side identity ledger tied to authoritative inventory state. Do not claim that arbitrary unknown NBT is preserved by stock PE 0.14 clients.

Fallback mapping allocation must be centralized and collision-checked. Two logical identities must not occupy the same fallback tuple within a client profile unless an explicit, safe contextual multiplexing rule exists.

## 5.1 Player inventory identity ledger

Player inventories maintain a server-side slot identity ledger alongside the ordinary item list. Each entry records the slot index, logical identifier, fallback item ID/metadata, and authoritative stack count. The ledger is serialized into the player's existing NBT save data under a TerraCore-owned tag and restored only when the loaded slot still matches the recorded fallback tuple and count.

All authoritative PlayerInventory writes update the ledger. Existing identities are preserved for same-type stack reductions. Inventory transaction groups snapshot identity sources before applying a transaction, then transfer the identity to destination player slots only when the moved stack counts and fallback tuple reconcile exactly.

The server-side ledger now covers player inventories and the supported tile inventories (chest, furnace, brewing stand, dispenser, dropper, and hopper). Tile ledgers are persisted separately from legacy item NBT and restored only after the corresponding item slots have loaded and passed tuple/count validation. Inventory reads rehydrate registered custom PHP item classes from the ledger. Exact identity transfer is connected to regular inventory transactions (including double-chest side-slot normalization), hopper movement, player drops, death drops, dropped-item pickup, registered crafting outputs, and item-frame storage/removal/break drops. Ambiguous fallback merges and unresolvable transaction paths remain fail-closed. Do not bypass this guard or infer identity from a client-provided NBT marker.

The ledger is authoritative. Player and container item stacks do not depend on a client-visible marker; dropped-item entities and item frames persist their logical identity in separate server-side root tags, which are not included in their PE 0.14 spawn representations. Client-specific item markers and packet projection remain deferred until a compatible capability handshake and outbound/inbound packet normalization are implemented.

## 5. Block identity and persistence

Custom blocks require a separate world-state representation. A network-only ID substitution is insufficient because block behavior, collision, lighting, updates, drops, and chunk persistence must remain authoritative.

The world storage layer must preserve logical block identity and required state. The network projection may display a vanilla fallback to unmodified clients and a custom visual to compatible clients. Every mutation path (place, break, update, explosions, pistons if supported, chunk load/unload, and save) must keep the identity ledger consistent.

Do not implement custom blocks by globally aliasing a vanilla block ID or by storing identity only in transient memory.

## 6. Current PHP plugin registration API

The current server exposes the registry through `Server::getIdentityRegistry()`. A plugin can register a namespaced identity during `onEnable()` and instantiate its own Item subclass:

```php
use pocketmine\identity\ItemIdentity;
use pocketmine\item\Item;
use pocketmine\item\WoodenSword;
use pocketmine\plugin\PluginBase;

class MagicSword extends WoodenSword{}

class MagicSwordPlugin extends PluginBase{
    public function onEnable(){
        $this->getServer()->getIdentityRegistry()->registerItem(
            new ItemIdentity("example:magic_sword", MagicSword::class, Item::WOODEN_SWORD, 0)
        );
    }

    public function createMagicSword(){
        return $this->getServer()->getIdentityRegistry()->createItem("example:magic_sword", 1);
    }
}
```

This API currently provides registration, collision-checked fallback mapping, server-side class-to-identity lookup, a registry factory, and lazy rehydration of the registered PHP item class from a validated inventory ledger. Custom classes may provide a static `fromFallback(Item $item)` factory when their constructor is non-standard. It does **not** yet register the custom class in the global `Item::get()` factory, add a built-in `/give` integration, or provide a client-specific outbound item projection. Plugins should instantiate their registered class directly and must not assume that an unmodified PE 0.14 client can distinguish two logical items that share the same fallback representation.

## 7. Shared APIs (target contracts)

- `IdentityRegistry`: register and resolve namespaced logical identities.
- `FallbackMapper`: reserve and resolve per-client-profile fallback tuples.
- `ClientCapabilities`: record negotiated client loader/protocol/content capabilities.
- `ClientProjection`: produce the correct outbound representation for a client profile.
- `IdentityResolver`: resolve inbound actions using server-authoritative state.
- `NetworkTranslator`: translate supported packets without trusting client-provided identity claims.

These are target API names, not a claim that the current repository already implements them.

## 8. Initial implementation order

1. Inspect the existing item, block, inventory, NBT, packet, chunk, and save/load paths.
2. Implement a server-side logical item identity registry and collision-safe fallback mapper without changing vanilla behavior.
3. Add plugin-facing registration and lookup APIs.
4. Expand Server Mod APIs with explicit versioned service contracts and integration tests.
5. Integrate Mod-provided item/block/entity registrations with authoritative storage and vanilla-client-safe network representations.
6. Test persistence and every inventory lifecycle operation.
7. Design custom block identity storage separately; do not reuse item NBT assumptions.
8. Add entity identity and vanilla-client-safe representation after item/block foundations are stable.

## 9. Compatibility and release constraints

- Target the bundled PHP 7.2.8 ZTS runtime; avoid syntax or APIs unavailable there.
- Preserve existing Genisys/PocketMine plugin API and PHAR naming.
- Do not modify production/main releases during development.
- Develop and validate on `grassmc-newterrain`; CI success is not a substitute for PE 0.14 client testing.
- Existing worlds must remain readable. Any storage format change requires versioning, migration, backup, and rollback tests.
- Client Mod loading is out of scope. All supported features must target the unmodified PE 0.14.x client.
