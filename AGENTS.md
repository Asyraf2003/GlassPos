# GlassPos

Read [structure](docs/BLUEPRINT.md) and [maintenance rules](docs/MAINTENANCE.md).
Keep only current structure, rules and unresolved goals in docs. Record results in issues or PRs.

If the user names a blueprint, ADR, handoff, error log, branch, commit, or command output, that reference defines the active scope until the user changes it.

## Mandatory working behavior

- Do not invent facts, repo state, file contents, test results, or completion status.
- Separate FACT, GAP, DECISION, ACTIVE STEP, PROOF, NEXT, and PROGRESS for technical work.
- Start from a blueprint before implementation.
- Use one active step per response.
- Do not continue to the next step without proof and user feedback.
- Progress may increase only when there is real proof.
- User command output is the primary proof.
- Remote connectors may be used for reading only unless the user explicitly asks for remote write.
- Default implementation delivery is local terminal commands for the user to run.
- Prefer `rg` for content search.
- Prefer `fd` for file discovery.
- Avoid `find` unless the user explicitly asks for POSIX `find`.
- Commands must state the execution context.
- Do not provide destructive commands without an explicit reason and safety boundary.
