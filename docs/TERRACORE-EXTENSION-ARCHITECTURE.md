# TerraCore 0.14X Server Mod and Plugin Architecture

Status: the Server Mod Loader supports directory and PHAR packages, JSON manifests, namespaced IDs, API compatibility checks, hard/soft dependency ordering, lifecycle callbacks, Mod data directories, and versioned service registration. The loader remains experimental. CI validation does not replace testing with a real PE 0.14.x client.

## 1. Core compatibility rule

**A Server Mod may strengthen or extend existing vanilla PE 0.14.x mechanics only. It must not add content that the unmodified client cannot identify, display, or interact with correctly.**

Players use the original, unmodified PE 0.14.x client. No client Mod Loader, client installation, resource pack, custom renderer, capability handshake, or client-side protocol extension is part of this project.

Allowed directions include:
- Improve or extend existing vanilla gameplay rules and mechanics.
- Adjust existing vanilla item and block behavior without inventing new client-visible IDs.
- Extend existing entity AI, combat rules, damage calculations, spawning, and server-side behavior while using entity types the client already knows.
- Improve world generation using blocks, biomes, and data representations supported by the original client.
- Add server-side administration, anti-cheat, logging, persistence, performance diagnostics, and compatibility logic.
- Add mechanics that are represented through existing vanilla items, blocks, entities, menus, and packets, provided the original client can use them normally.

Not allowed:
- New block IDs, block models, block textures, or block render states.
- New item IDs, item models, item textures, or client-unknown item metadata.
- New entity types, entity models, animations, or render assets.
- Custom particles, UI elements, sounds, or visual effects unavailable to the original client.
- Client resource packs, custom protocol fields, or packets the PE 0.14.x client does not understand.
- Any feature whose correct use requires a client-side Mod or a modified client.

A vanilla fallback is not permission to create an invisible or misleading custom content system. If a feature cannot be represented and used correctly with existing vanilla client content, do not implement it. Prefer extending the behavior of an existing vanilla object rather than creating a new logical object with a fallback appearance.

## 2. Server Mods and PHP Plugins

### Server Mods
Server Mods run inside the TerraCore server process with trusted PHP process privileges. They can extend server-side mechanics and access documented low-level extension points. They are arbitrary PHP code, not a sandbox. Only install trusted packages.

The loader requires each Mod manifest to declare `"client_compatibility": "vanilla-pe-0.14"`. This is an explicit compatibility declaration, not a sandbox or a proof that arbitrary code obeys the policy. Mod authors remain responsible for staying within the supported vanilla protocol and content set. Mods that violate this policy are unsupported.

### PHP Plugins
PHP Plugins retain the existing Genisys/PocketMine plugin API for commands, permissions, gameplay rules, player-facing features, economy, events, and persistence through supported APIs. Plugins may consume documented, versioned services exposed by Server Mods. Plugins do not gain implicit kernel privileges.

### Authority and dependency direction
- Server state is authoritative.
- Server Mods may expose namespaced, explicitly versioned services through `ServerModManager`.
- PHP Plugins may call documented public services.
- Client input and client-supplied metadata are untrusted.
- Server Mod code executes with PHP process privileges; the loader does not isolate or sandbox it.

## 3. Server Mod package format

The loader scans `mods/` when `experimental.mods: true`:

- Directory package: `mods/<folder>/mod.json` and its declared entry file.
- PHAR package: `mods/<name>.phar` with `mod.json` at the PHAR root.

Example manifest:

```json
{
  "id": "example:sample",
  "name": "Sample Server Mod",
  "version": "1.0.0",
  "api": "1.0.0",
  "client_compatibility": "vanilla-pe-0.14",
  "main": "example\\\\sample\\\\Main",
  "entry": "src/Main.php",
  "depend": [],
  "softdepend": [],
  "description": "Example vanilla-mechanics Server Mod",
  "authors": ["Example"]
}
```

The main class implements `pocketmine\\mod\\ServerMod` and provides `onLoad(Server $server)`, `onEnable(Server $server)`, and `onDisable(Server $server)`.

The loader validates required fields, the vanilla-client compatibility declaration, semantic Mod versions, namespaced IDs, entry paths, API compatibility, main-class ownership, duplicate IDs, dependencies, and hard dependency cycles. It loads all Mods before enabling them, then enables in dependency order. Shutdown disables Mods in reverse order.

The loader API version is `1.0.0`. Mod data is stored separately under `mod-data/<mod-id>/`. Services are registered with namespaced IDs and explicit semantic API versions through:

```php
$server->getServerModManager()->registerService(
    $ownerModId,
    "example:mechanics",
    "1.0.0",
    $service
);
$service = $server->getServerModManager()->getService("example:mechanics", "1.0.0");
```

Exact service API version matching is required. Services owned by a Mod are removed after that Mod is disabled.

Any discovered Mod with an invalid manifest, missing hard dependency, dependency cycle, incompatible API, entry/load failure, or enable failure aborts startup. The `mods` experimental switch remains disabled by default.

## 4. Existing item-identity work

The repository contains server-side item identity and inventory-ledger foundations. These are not permission to introduce new client-visible item types. Any identity that cannot be represented and used correctly by the stock PE 0.14.x client must remain unavailable to gameplay and must not be exposed as a supported Mod feature.

Do not add custom item registrations, custom block registrations, or custom entity registrations to the Server Mod API. Do not implement custom content by assigning a vanilla fallback ID and assuming that this makes it visually or behaviorally equivalent.

## 5. Implementation and release constraints

- Target the bundled PHP 7.2.8 ZTS runtime.
- Preserve the existing Genisys/PocketMine plugin API and PHAR naming.
- Develop on `grassmc-newterrain`; do not change production/main releases during development.
- Existing worlds must remain readable. Any storage format change requires versioning, migration, backup, and rollback tests.
- Test every gameplay feature using an unmodified PE 0.14.x client.
- CI success proves build and automated test success only; it does not prove that the feature is correctly rendered or playable on a real client.
- Client Mod loading is permanently outside the scope of this architecture.
