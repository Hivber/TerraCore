# TerraCore branch-state reconciliation

Branch checked: `grassmc-newterrain`
Checked against: `README.md` and `docs/audits/modern-server-code-audit.md`
Date: 2026-12-06

## Why this note exists

The living source audit records code paths and architectural findings. It must not be read as a declaration that every inspected subsystem is wired into the shipped runtime or enabled by default. The branch README is an explicit statement of supported and exposed functionality and must be reconciled with code-level findings before a feature is reported as available.

## Verified branch behavior from source and configuration

The source tree is under `extracted-source/`; the root repository does not contain a top-level `src/` directory. All subsequent file references must use the extracted-source prefix.

Verified from the current source branch:

- `Server::generateLevel()` selects `density3d` when no generator is explicitly supplied and the configured level type is `DEFAULT`. Existing worlds and explicitly selected generators are not changed by this default selection.
- `Server` registers `Density3D` and `Normal` as generator implementations. Normal remains available as an explicit compatibility option.
- Density3D evaluates a 3D density function per voxel in absolute X/Y/Z coordinates, uses 3D cave and geological noise, and has aquifer pressure/barrier/reservoir fields. Broad continentalness, mountain envelope, erosion, river/lake strengths and climate/biome selection still use horizontal climate/hydrology samples. Its current surface-body scan stops density evaluation after the first exterior air cell in each X/Z column to prevent detached density shelves.
- `experimental.yml` does not expose a Density3D enable/disable flag. The `newterrain` entry is a compatibility placeholder and does not choose the generator.
- `ServerModManager` is imported, instantiated and invoked during startup only when `experimental.mods: true`; failures are logged and abort startup. It is not merely a disconnected class.
- The independent Server Mod Loader is therefore implemented and wired, but remains disabled by default. Server Mods execute trusted PHP with server-process privileges and are not sandboxed.
- The original PHP plugin loader remains active. The optional PHP compatibility layer is separately gated by `experimental.php-plugin-compatibility`.
- CI success remains distinct from real PE 0.14.3 client/gameplay acceptance.

## Reconciliation rules

1. Distinguish **class exists**, **startup wiring exists**, **configuration exposes it**, **default selection/enabling**, and **real-client behavior verified**.
2. Do not call Density3D a pure 3D noise-only terrain model: macro climate and hydrology inputs are horizontal fields, while the terrain density and cave/aquifer/geology sampling are 3D.
3. Do not claim that Density3D permits arbitrary floating density islands; current generation deliberately keeps a continuous surface body per X/Z column.
4. Do not describe Realistic as an available generator; the current branch registers Normal and Density3D, and the build workflow explicitly rejects the old Realistic implementation.
5. Preserve PE 0.14.x compatibility: 128-block world height, legacy block/item/biome/entity identifiers and packets understood by the original client.
6. CI does not establish client-side visual correctness, long-run chunk continuity or performance on the user's Termux device.

## Required next source-level checks

- Continue Density3D biome/feature determinism and cross-chunk structure placement review; Flower and NetherLava now use the chunk-seeded Random stream instead of global mt_rand.
- Complete PHP plugin compatibility cache publication/failure-path review and add failure-injection tests.
- Complete Server Mod lifecycle failure rollback tests, including failures during onLoad and onEnable; onLoad failure and onEnable/onDisable failure cleanup are now covered by rollback tests.
- Continue Level block update, lighting, collision and AI hot-path review; McRegion multi-sector compaction corruption is now fixed and regression-tested.
- Benchmark generation, population, lighting, serialization and disk persistence separately before changing concurrency or queue limits.

This note is a state reconciliation, not a claim that the remaining source audit or runtime validation is complete.


## Lighting status still open

The current branch still has no dynamic skylight propagation: `Level::updateBlockSkyLight()` is empty, and chunk skylight population only fills direct vertical columns. This is recorded as an unresolved functional limitation, not a completed audit item. A proper repair needs cross-chunk propagation/removal and block-opacity handling; a column-only patch would be incomplete.


## Storage maintenance state

McRegion compaction now preserves full multi-sector chunks, updates allocations when compression expands or shrinks, rejects overlapping sector ranges before moving data, and has regression coverage. The existing provider garbage-collection path only evicts idle region handles; automatic scheduling of the slow compaction routine remains unimplemented.
