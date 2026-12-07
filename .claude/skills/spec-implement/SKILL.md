---
name: spec-implement
description: Implement an approved plan task by task with TDD (test-engineer writes failing tests, api-implementer or mobile-implementer makes them pass). Use when the user asks to build or continue building a planned spec.
argument-hint: "<spec number> [task id, e.g. T3]"
---

# /spec-implement

Arguments: **$ARGUMENTS**. The first token is the spec number. The optional second token is a single task to run.

Preconditions: `plan.md` is `status: approved` and the containers are running (`docker compose ps`). If the spec status is `planned`, set it to `in-progress`.

For each unchecked task in `tasks.md` (or only the requested one), in order:

1. **Red:** delegate to **test-engineer**, which writes tests for the task's ACs and confirms they fail for the right reason.
2. **Green + refactor:** delegate by the task's layer tag: `[api]` → **api-implementer** (must finish with tests, Pint and PHPStan green), `[mobile]` → **mobile-implementer** (must finish with `npm test`, lint and typecheck green). Pass the task text, the failing test paths, and the plan section.
3. If the task touched `database/migrations`, delegate to **db-designer** in review mode, and fix any blocking findings.
4. Tick the task and report one line to the user: `T<n> ✅ <summary> (<tests passed>)`.
5. Stop and ask the user when any of these happens:
   - a task fails twice
   - the plan or spec turns out to be wrong
   - a task needs a new dependency (composer or npm package) that the plan does not name

When all tasks are ticked, suggest `/spec-verify NNN`.
