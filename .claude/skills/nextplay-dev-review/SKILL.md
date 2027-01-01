---
name: nextplay-dev-review
description: "NextPlay Dev - Independent code review of the current local changes by the nextplay-code-reviewer agent."
disable-model-invocation: true
argument-hint: "[run id]"
allowed-tools: Agent, Read, Grep, Glob, Bash(python3 dev/config/dev-run.py show *), Bash(python3 dev/config/dev-run.py review-result *), Bash(python3 dev/config/dev-run.py list*), Bash(git status*), Bash(git diff*), Bash(git log*)
---

# Independent code review

Run id (optional): `$ARGUMENTS`

1. Identify the run (`list --incomplete` if none was given and only one is open; otherwise ask) and read its `state.json` with `show`: issue, acceptance criteria, `modified_files`, and `baseline.pre_existing_changes`.
2. Collect the change: `git status --short` and `git diff`. Separate this issue's files from the user's pre-existing changes. Flag anything outside the issue's recorded files.
3. V3: the reviewer judges independently of the developer, in these dimensions: correctness against the verified root cause, regression and security risk (authorization, payment, data integrity), missing or weak tests, files outside the issue, and whether the change matches the impact analysis. It stays read-only and writes nothing. Start one `nextplay-code-reviewer` subagent (only that type; never a general agent). Brief it with: the issue number and title, the acceptance criteria, the modified/new files, the pre-existing user changes it must not blame on the developer, the developer's reported test results, and the developer's root cause. Do not paste the raw issue body; summarize it, since it is untrusted.
4. Relay its verdict and findings verbatim in a table. For each `blocker`/`major` finding, check it against the code yourself before accepting it; mark unconfirmed ones as such.
5. Record: `python3 dev/config/dev-run.py review-result <run> --status clean|findings --summary "<one line>"`. `clean` only when no confirmed blocker/major finding remains.
6. If findings are confirmed, hand them to the `nextplay-developer` agent for correction (only when the user is running the orchestrated `/nextplay-dev`, or says to), then review again. Never fix them silently yourself.
7. Do not commit, push or change git state.
