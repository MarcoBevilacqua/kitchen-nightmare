---
name: spec-verify
description: Verify an implemented spec, or one phase of it, end to end. Produces specs/NNN/review.md with an AC traceability matrix and findings, and marks the spec done when every phase passes. Use before opening a PR or when the user asks whether a feature (or its MVP) is complete.
argument-hint: "<spec number> [phase, e.g. mvp | phase2]"
---

# /spec-verify

Arguments: **$ARGUMENTS**. The first token is the spec number; the optional second token is a phase as named in the spec's traceability table and `tasks.md`. Without a phase, every AC is in scope.

1. Delegate to the **spec-reviewer** subagent with the spec number and the phase. It writes `specs/NNN-*/review.md` (a new section per run, latest first).
2. Show the user the traceability matrix (in-scope ACs, plus the deferred ones listed separately) and the findings ranked by severity.
3. If the verdict is **changes required**, offer to fix the gaps: the layer's implementer, writing the missing test first (test-engineer only for gaps in `critical tests` areas). After the fixes, re-run this skill with the same phase.
4. If the verdict is **ready**:
   - for a phase that is not the last: the spec stays `in-progress`; confirm the review records "<phase> verified" and suggest the next phase.
   - for the last phase, or a run without a phase: confirm the spec status is `done`.
   Then draft a PR description with these sections:
   - Summary (from spec §1; name the phase if any)
   - ACs covered (and ACs deferred to a later phase)
   - Migrations
   - Screenshots TODO
   - Test evidence
