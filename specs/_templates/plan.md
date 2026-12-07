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

## 4. API contract (`/api/v1`)
| Method | URI | Name | Middleware | Controller@action | Request fields | Response (Resource) | Errors | ACs |
|---|---|---|---|---|---|---|---|---|

<!-- Resource JSON shapes (one block per Resource). mobile/src/api/types.ts must mirror these. -->

## 5. Mobile app (`mobile/`)
| Screen (expo-router path) | Hooks / API calls | States (loading/empty/error/success) | Native APIs (camera, files…) | ACs |
|---|---|---|---|---|

- New Expo packages (installed with `npx expo install`), one line each on why:

## 6. Test strategy
| AC | Test (PHPUnit Class::method or Jest file › name) | Layer (api/mobile) | Type (feature/unit/component) |
|---|---|---|---|

## 7. Risks, trade-offs, alternatives considered

## 8. Rollout
<!-- Feature flag? Migration safety on large tables? Seed data? -->
