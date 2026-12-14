---
name: spec-new
description: Start a new feature specification from a rough idea. Creates specs/NNN-slug/spec.md (draft) and drives clarification with the user. Use when the user proposes a new feature or a change in behaviour.
argument-hint: "<feature idea in plain language>"
---

# /spec-new

Feature idea: **$ARGUMENTS**

1. Delegate to the **spec-analyst** subagent with the idea above. Ask it to create the draft spec and return the ACs and open questions. Remind it of the project rule **MVP = bare minimum**: only what the feature needs to work end to end in its simplest form (plus security, privacy, data integrity) is `[MVP]`; everything else is `[later]`.
2. Show the user the spec path, the ACs as a short list, and the open questions. Use the AskUserQuestion tool for the questions and offer the analyst's suggested defaults as the first option.
3. Write the answers back into the spec. Move each resolved question into the relevant section (rules, ACs, out of scope) and remove it from Open questions. Add a changelog line.
4. Repeat until there are no open questions. Then ask the user to approve the spec. Only after explicit approval set `status: approved`.
5. Suggest the next step: `/spec-plan NNN`.

Do not write any application code in this skill.
