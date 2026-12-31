# NextPlay development workflow

Manual slash commands (Claude Code desktop, Slash commands menu). Everything happens locally first; nothing is committed or pushed without your explicit approval.

| Command | Purpose |
|---|---|
| `/nextplay-dev [issue#]` | Full orchestrated run: sync, issue, implement, test, review, QA, approval, commit/push |
| `/nextplay-dev-next` | List open GitHub issues and pick one |
| `/nextplay-dev-sync` | Verify and synchronize the repository (fetch, fast-forward only) |
| `/nextplay-dev-review` | Independent code review of the current changes |
| `/nextplay-dev-verify` | Independent QA handoff to the existing `website-qa` agent |
| `/nextplay-dev-commit` | Final approval, commit and push for a QA-passed run |
| `/nextplay-dev-status` | Show runs, resume points and repository state |

Agents: `nextplay-developer` (implements), `nextplay-code-reviewer` (read-only review). QA uses the existing `website-qa` agent unchanged.

## GitHub MCP

This workflow does not install or configure a GitHub MCP server. If none is connected, the skills stop at issue retrieval and say so. To enable one, add a `github` server to `.mcp.json` yourself with a read-only, repository-scoped token supplied through your own environment (never written to the repo), restart Claude Code and approve it in `/mcp`. The skills use read operations only (list issues, read issue, read comments). `gh` is not used.

## State and reports

- `dev-reports/runs/<DEV-id>/state.json`: the resumable run record (written only by `dev/config/dev-run.py`).
- `dev-reports/runs/<DEV-id>/report.md`: human-readable report from `dev/templates/run-report-template.md`.
- `dev-reports/issues/issue-<n>/latest.json`: pointer to the newest run for an issue.
- `dev-reports/` and `qa-reports/` are git-ignored and never staged.

## Safety gates (enforced by `dev-run.py`, not just by prose)

- `sync-check`: validates origin is `nazrulislam01865/NextPlaySportswear`, upstream exists, classifies behind/ahead/diverged/dirty. Only `sync-ff` may move HEAD, and only for a clean, strictly-behind branch.
- `qa-attempt`: "passed" needs a report file, passing tests and a clean review; blocked or missing authorization is never "passed"; the third failed QA marks the run `blocked`.
- `approve` / `commit-gate`: approval is void if code changed after QA, the remote branch moved, or the destination is `main` without explicit approval.
- `stage-check`: refuses env files, QA/dev reports, keys, dumps, and any file not recorded as part of the issue.

## Tests of the workflow

`python3 -I dev/tests/test_workflow.py` builds throw-away git repositories in a temp directory (bare "remote", clones) and exercises every scenario. It never touches this repository, a database or the network.
