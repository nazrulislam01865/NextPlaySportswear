---
name: nextplay-dev-sync
description: "NextPlay Dev - Verify the repository and synchronize it with origin (fetch, fast-forward only). Never discards changes."
disable-model-invocation: true
allowed-tools: Bash(python3 dev/config/dev-run.py sync-check*), Bash(python3 dev/config/dev-run.py preflight*), Bash(python3 dev/config/dev-run.py sync-ff), Bash(git status*), Bash(git branch*), Bash(git log*), Bash(git remote*), Bash(git rev-parse*)
---

# Repository synchronization

Run from the main conversation. This skill changes nothing except a fast-forward of a clean, strictly-behind branch.

1. Verify the project root is the NextPlay Sportswear repository: `git rev-parse --show-toplevel` must be the working directory, and it must contain `dev/config/project.json`.
2. Run `python3 dev/config/dev-run.py preflight --fetch` (V3: the same classification with an explicit action `proceed`, `fast_forward` or `stop`, the existing local changes that will be preserved, and the stop reason) or `sync-check --fetch`. It validates that `origin` is the repository in `dev/config/project.json`, that an upstream on `origin` exists, runs `git fetch origin`, and classifies the branch. Report: branch, origin (credentials are already redacted), upstream, ahead/behind, tracked and untracked changes, and which of those are the user's existing work.
3. Act on `verdict`:
   - `up_to_date`: nothing to do.
   - `ahead`: tell the user there are unpushed local commits. Do not push.
   - `behind_clean`: run `python3 dev/config/dev-run.py sync-ff`, then confirm `behind` is 0 and `head` equals the upstream SHA it printed.
   - `diverged`, `dirty_and_behind`, `no_upstream`, `upstream_not_origin`, `origin_mismatch`, `fetch_failed`, `detached_head`, `wrong_root`, `not_a_repository`: **stop**. Explain, and ask the user how to proceed.
4. Never stash, reset, pull, rebase, merge (other than the script's `--ff-only`), clean, checkout files, switch branches, force anything, or resolve conflicts. Changing branches needs the user's approval first.
5. Record the baseline commit SHA in your reply (the `head` after any fast-forward).
