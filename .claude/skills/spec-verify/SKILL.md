---
name: spec-verify
description: Verify an implemented spec end to end. Produces specs/NNN/review.md with an AC traceability matrix and findings, and marks the spec done if everything passes. Use before opening a PR or when the user asks whether a feature is complete.
argument-hint: "<spec number>"
---

# /spec-verify

Spec: **$ARGUMENTS**

1. Delegate to the **spec-reviewer** subagent. It writes `specs/$ARGUMENTS-*/review.md`.
2. Show the user the traceability matrix and the findings ranked by severity.
3. If the verdict is **changes required**, offer to fix the gaps. Fixing means test-engineer first, then api-implementer or mobile-implementer depending on the layer. After the fixes, re-run this skill.
4. If the verdict is **ready**, confirm that the spec status is `done`. Then draft a PR description with these sections:
   - Summary (from spec §1)
   - ACs covered
   - Migrations
   - Screenshots TODO
   - Test evidence
