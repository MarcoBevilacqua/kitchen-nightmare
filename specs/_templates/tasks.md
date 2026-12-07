---
spec: NNN
---

# Tasks: <Feature title>

Rules: one task = one small, reviewable change, tagged `[api]` or `[mobile]`. Write the test first. API tasks come before the mobile tasks that consume them.
Tick `[api]` tasks only when tests, Pint and PHPStan are green, and `[mobile]` tasks only when `npm test`, lint and typecheck are green.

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
