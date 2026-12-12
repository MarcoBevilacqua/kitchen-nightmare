---
spec: NNN
---

# Tasks: <Feature title>

Rules: one task = one vertical slice sized for one agent run, tagged `[api]` or `[mobile]`, grouped by phase. Tests come first (by the implementer, or by test-engineer for tasks marked `critical tests`). `db review` marks the task after which db-designer reviews the phase's migrations; `blocked` marks tasks waiting on user input. Only the orchestrator ticks tasks.
Per task: the task's own tests (+ Pint and PHPStan for `[api]`, typecheck for `[mobile]`). Full gates (all tests, Pint, PHPStan / `npm test`, lint, typecheck) at the end of each track.
Phases: `mvp` = …; `phase2` = ….

- [ ] T1 [api]: Migration + model + factory for `<entity>` (AC-…)
  - test: `tests/Unit/...` or `tests/Feature/...`
- [ ] T2 [api]: Action `<Verb><Noun>` + endpoint, Form Request, Policy, Resource (AC-…)
  - test: `tests/Feature/Api/V1/...` (`postJson`, `Sanctum::actingAs`)
- [ ] T3 [api]: Edge cases & authorization denials (AC-…)
- [ ] T4 [mobile]: API types + client function + TanStack Query hook (AC-…)
  - test: `mobile/src/.../*.test.ts`
- [ ] T5 [mobile]: Screen `mobile/src/app/<path>.tsx` with loading/empty/error/success states (AC-…)
  - test: `mobile/src/app/.../*.test.tsx` (React Native Testing Library)
- [ ] T6: Run `/spec-verify NNN`
