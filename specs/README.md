# Feature Specifications

This folder is the single source of truth for **what** the application does and **why**.
AI agents and humans both read from here and write to it. Code only follows from approved specs.

## Layout
```
specs/
  _templates/          spec.md, plan.md, tasks.md: copy these, don't edit in place
  glossary.md          ubiquitous language (domain terms used in specs, code, and UI)
  001-short-slug/
    spec.md            WHAT and WHY: user stories, acceptance criteria (owner: product)
    plan.md            HOW: data model, components, routes, risks (owner: architect)
    tasks.md           ordered, test-first task list (owner: implementer)
```

## Lifecycle (`status:` in spec.md front matter)
`draft` → `approved` → `planned` → `in-progress` → `done`  (or `rejected` / `superseded-by: NNN`)

| Step | Command | Agent | Output |
|---|---|---|---|
| Specify | `/spec-new "idea"` | spec-analyst | `spec.md` (draft) with open questions |
| Clarify | (conversation) | spec-analyst | questions resolved, status `approved` by a **human** |
| Plan | `/spec-plan 001` | laravel-architect + db-designer | `plan.md`, `tasks.md`, status `planned` |
| Implement | `/spec-implement 001` | test-engineer → api-implementer / mobile-implementer | code + tests, status `in-progress` |
| Verify | `/spec-verify 001` | spec-reviewer | traceability report, status `done` |

## Writing good acceptance criteria
Use EARS-style sentences. Each one is testable on its own and has a stable ID:

- **AC-1** *When* a cook marks an order as ready, *the system shall* notify the waiter assigned to that table.
- **AC-2** *While* an order is in status `cancelled`, *the system shall not* allow items to be added.
- **AC-3** *If* the kitchen has no stock for an ingredient, *then the system shall* show the dish as unavailable.

Never renumber ACs. Deprecate them instead (~~AC-2~~ removed in v2), because tests reference the IDs.
