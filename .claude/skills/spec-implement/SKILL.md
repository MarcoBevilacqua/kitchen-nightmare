---
name: spec-implement
description: Implement an approved plan with TDD, phase by phase, running the [api] and [mobile] tracks in parallel. Each task is normally done by one implementer that writes its tests first; test-engineer writes them only for tasks marked "critical tests". Use when the user asks to build or continue building a planned spec.
argument-hint: "<spec number> [phase, default mvp | phase2 | …] [task id, e.g. A1]"
---

# /spec-implement

Arguments: **$ARGUMENTS**. The first token is the spec number. The optional next token is a phase name as written in `tasks.md` (e.g. `mvp`, `phase2`) or a single task id (e.g. `A1`, `M3`, `T4`). With no phase, default to `mvp`; if every `mvp` task is already ticked, run the nearest later phase (in the order listed in `tasks.md`) that still has unchecked tasks. Say which phase was picked. A spec whose `tasks.md` has no phases is one single phase.

Preconditions: `plan.md` is `status: approved` and the containers are running (`docker compose ps`). If the spec status is `planned`, set it to `in-progress`.

## Tracks
Split the phase's unchecked tasks into two tracks by layer tag: `[api]` and `[mobile]`. Inside a track, run tasks in order. Run the two tracks in parallel (one agent per track at a time) when the API contract the mobile task needs is already fixed in `plan.md` and `mobile/src/api/types.ts` can be written from it; otherwise run the `[api]` task first. A task marked `blocked` is skipped and reported.

## Per task
1. **Tests:**
   - Task marked `critical tests`: delegate to **test-engineer** (red), then pass its failing test paths to the implementer.
   - Any other task: the implementer writes the tests first, confirms they fail for the right reason, then implements.
2. **Implement:** `[api]` → **api-implementer**, `[mobile]` → **mobile-implementer**. Pass the task text, its ACs, the plan sections, and any failing test paths. The implementer runs only the task's own tests plus the per-task checks in its definition of done.
3. **Database review:** when a task is marked `db review` (normally the last task of the phase that adds migrations), delegate to **db-designer** in review mode for all migrations added since the last review, and fix blocking findings before continuing.
4. **Tick** the task in `tasks.md` yourself (implementers never edit `tasks.md`, so parallel tracks do not conflict) and report one line: `<id> ✅ <summary> (<tests passed>)`.

## End of each track
Ask that track's implementer to run the full gates and fix what fails:
- `[api]`: `php artisan test --compact`, `vendor/bin/pint --dirty`, `vendor/bin/phpstan analyse` (in the container).
- `[mobile]`: `npm test`, `npm run lint`, `npm run typecheck` (in `mobile/`).

## Stop and ask the user when
- a task fails twice
- the plan or spec turns out to be wrong
- a task needs a new dependency (composer or npm package) that the plan does not name
- a task is blocked on input from the user

When every task of the phase is ticked and both tracks' gates are green, commit the phase and suggest `/spec-verify NNN <phase>`.
