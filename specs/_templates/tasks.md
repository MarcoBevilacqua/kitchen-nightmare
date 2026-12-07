---
spec: NNN
---

# Tasks: <Feature title>

Rules: one task = one small, reviewable change. Write the test first. Tick only when tests, Pint, and PHPStan are green.

- [ ] T1: Migration + model + factory for `<entity>` (AC-…)
  - test: `tests/Unit/...` or `tests/Feature/...`
- [ ] T2: Action `<Verb><Noun>` with validation & policy (AC-…)
  - test: `tests/Feature/...`
- [ ] T3: Livewire page `⚡<name>` + route (AC-…)
  - test: `Livewire::test(...)`
- [ ] T4: Edge cases & authorization denials (AC-…)
- [ ] T5: Run `/spec-verify NNN`
