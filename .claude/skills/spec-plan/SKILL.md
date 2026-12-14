---
name: spec-plan
description: Produce the technical plan and task breakdown (plan.md, tasks.md) for an approved spec. Use when a spec is approved and the user wants to move to design or implementation.
argument-hint: "<spec number, e.g. 001>"
---

# /spec-plan

Spec: **$ARGUMENTS** (resolve it to `specs/$ARGUMENTS-*/`)

1. Check that `spec.md` has `status: approved`. If it does not, stop and tell the user to finish `/spec-new` first.
2. Delegate to the **laravel-architect** subagent. It consults **db-designer** for the data model and writes `plan.md` and `tasks.md`. Remind it of the project rule **MVP = bare minimum**: MVP tasks build only what the `[MVP]` ACs need; every extra endpoint, command, screen, format or option goes into later-phase tasks.
3. Delegate the resulting migrations design to **db-designer** in review mode (design only, no files yet) and fold its findings into `plan.md`.
4. Present to the user:
   - the approach summary
   - new tables (name + key columns)
   - new routes and components
   - the AC → test map
   - the task list, and what was kept out of the MVP (so the user can pull items back in)
5. Ask the user to approve the plan. Once they approve, set `plan.md` `status: approved`.
6. Suggest the next step: `/spec-implement NNN`.
