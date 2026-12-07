---
spec: NNN
status: draft            # draft | approved
---

# Technical plan: <Feature title>

## 1. Approach summary
<!-- 5–10 lines: the shape of the solution and the main design decision with its rationale. -->

## 2. Data model (PostgreSQL)
| Table | Column | Type | Null | Default | Index / constraint | Notes |
|---|---|---|---|---|---|---|

- Migrations to create (in order):
- Enum-like columns: PHP backed enum + `CHECK` constraint?
- Data migration / backfill needed?

## 3. Domain layer
- Models (relations, casts, scopes):
- Actions (`app/Actions/...`):
- Policies / gates:
- Events / jobs / notifications:

## 4. UI layer (Livewire 4 + Flux)
| Component | Type (page/component) | Route | Responsibilities | ACs |
|---|---|---|---|---|

## 5. Routes & authorization
| Method | URI | Name | Middleware | Component/Controller |
|---|---|---|---|---|

## 6. Test strategy
| AC | Test class::method | Type (feature/unit/livewire) |
|---|---|---|

## 7. Risks, trade-offs, alternatives considered

## 8. Rollout
<!-- Feature flag? Migration safety on large tables? Seed data? -->
