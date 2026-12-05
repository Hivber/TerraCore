# TerraCore branch-state reconciliation

Branch checked: `grassmc-newterrain`
Checked against: `README.md` and `docs/audits/modern-server-code-audit.md`
Date: 2026-12-06

## Why this note exists

The living source audit records code paths and architectural findings. It must not be read as a declaration that every inspected subsystem is wired into the shipped runtime or enabled by default. The branch README is an explicit statement of supported and exposed functionality and must be reconciled with code-level findings before a feature is reported as available.

## Verified public feature state in README.md

The branch README currently states:

- The original Normal generator remains the default.
- Realistic continuous-height terrain is experimental and disabled by default.
- Density3D is a first-stage experimental prototype and disabled by default.
- Density3D still lacks complete 3D hydrology; caves, surface detail, performance and chunk continuity require in-game testing.
- The plugin system retains the original Genisys/PocketMine mechanism.
- `mods: true/false` is only a reserved configuration option; the core currently has no Mod Loader and does not load Mods.
- CI success is not equivalent to PE 0.14.3 client/gameplay acceptance.

These are the supported feature claims until source wiring and runtime tests demonstrate otherwise.

## Reconciliation rules for subsequent audits

1. Distinguish **code exists**, **startup wiring exists**, **configuration exposes it**, **feature is enabled**, and **real-client behavior is verified**. These are separate states.
2. A prior static review of `ServerModManager.php` or related classes does not by itself prove that a Mod Loader is connected to the active startup path. The README currently says it is not available; verify entry-point registration, configuration gating, load invocation and shutdown handling before changing that statement.
3. A Density3D implementation or its 3D noise functions do not prove a complete 3D density-volume terrain model. Keep its current status as an experimental first-stage prototype until behavioral tests demonstrate density continuity, fluid behavior, cave connectivity, chunk-border determinism and acceptable generation cost.
4. Do not describe the experimental Realistic generator or Density3D as production-ready based on CI alone.
5. Preserve the PE 0.14.x compatibility boundary: 128-block world height, legacy block/item/biome/entity identifiers and packets understood by the original client.

## Required next source-level checks

- Trace the actual server entry point and configuration bootstrap to determine whether any Mod manager classes are registered or invoked.
- Trace Density3D registration, selection and fallback paths; confirm that the default remains Normal and that existing worlds are not silently switched.
- Inspect the source tree at the current branch head before relying on paths or findings from an earlier audited revision.
- Add behavior-level tests and real PE 0.14.3 client verification before promoting any experimental feature status.

This note is a state reconciliation, not a claim that the remaining source audit or runtime validation is complete.
