# GitLab MR Contribution Workflow

Reference guide for contributing to Drupal.org issues via GitLab merge requests.

Merge requests fall under Drupal.org's
[AI contribution policy](https://www.drupal.org/docs/develop/issues/issue-procedures-and-etiquette/policy-on-the-use-of-ai-when-contributing-to-drupal).
See `ai-contribution-policy.md` in this directory before pushing.

---

## Initial Setup

### 1. Discover the fork

```bash
drupalorg issue:get-fork <nid> --format=llm
```

Outputs:
- `remote_name` — git remote alias (format `<projectMachineName>-<nid>`, e.g. `drupal-3574743`)
- `ssh_url` / `https_url` — fork clone URLs
- `gitlab_project_path` — full GitLab namespace/path for the fork (e.g. `issue/drupal-3574743`)
- `branches` — existing branches on the fork

If `branches` is empty, no one has pushed to the fork yet. You may need to
create the fork and push an initial branch via GitLab's web UI first.

### 2. Add the fork as a git remote

```bash
drupalorg issue:setup-remote <nid>
```

This is idempotent: if the remote already exists it skips the `git remote add`
step and always runs `git fetch` to update remote refs.

The project that owns the fork is resolved in this order:

1. An explicit qualifier (`project#<nid>` or a work-item URL). No Drupal.org
   request is made.
2. The `project/<name>` remote of the current repository, checked against the
   Drupal.org node when one exists. A mismatch is an error.
3. The Drupal.org node lookup.

GitLab work-item ids on migrated projects can collide with unrelated Drupal.org
node ids, so pass `project#<nid>` for work items whenever you know the project.

### 3. Check out an issue branch

```bash
# In interactive mode: presents a choice of available branches
drupalorg issue:checkout <nid>

# In non-interactive / agent mode: specify the branch explicitly
drupalorg issue:checkout <nid> <branch-name>
```

Branch names follow the convention `<nid>-<short_slug>`, e.g. `3001234-fix_cache` (slugs use underscores).

---

## Making Changes

Read the issue thread first (`issue:show <nid> --with-comments --format=llm`)
and check the MR `author` in `mr:list` output. Pushing to an MR the user did
not author requires the author's knowledge and a disclosing comment.

Match the project's commit style (`git log --oneline -5`). The
[Drupal.org format](https://www.drupal.org/docs/develop/git/git-for-drupal-project-maintainers/the-format-of-the-git-commit-message)
is `<type>: #<nid> <summary>`, where `<type>` is `fix`, `feat`, `docs`, `test`,
`refactor`, `perf`, `ci`, `task`, or `revert`.

```bash
# Edit files, run local checks (phpcs, phpunit, phpstan), then stage and commit
git add -p
git commit -m "<type>: #<nid> <short description>"

# Push to the fork (tracking is set up automatically by issue:checkout)
git push
```

Pushing to a tracking branch automatically updates the existing MR on GitLab.
No separate MR update step is needed.

When AI generated entire functions, classes, scaffolding, or long documentation
blocks, the MR description needs a disclosure before review is requested:

```
AI-Generated: Yes (Claude Code drafted <what>; I reviewed and tested it).
```

---

## Monitoring the MR

### List MRs for the issue

```bash
# Default: opened MRs only
drupalorg mr:list <nid> --format=llm

# Include other states
drupalorg mr:list <nid> --state=merged --format=llm
drupalorg mr:list <nid> --state=all --format=llm
```

`mr:list <nid>` only returns MRs opened from that issue's fork
(`issue/{project}-{nid}`). The `issue_fork` field names the fork the list was
scoped to. An empty list means the issue has no fork or no MRs in the requested
state, never that MRs live elsewhere. To list every MR on a project, pass the
project path instead: `mr:list project/drupal`.

`--format=llm` output includes IID, title, source branch, state, mergeability,
conflicts, whether blocking discussions are resolved, detailed merge status,
author, last-updated timestamp, and description for each MR.

### Review MR content

```bash
# Files changed in the MR
drupalorg mr:files <nid> <mr-iid>

# Full unified diff
drupalorg mr:diff <nid> <mr-iid>
```

`mr:diff` and `mr:files` support `--format=text` (default) and `--format=json`.

### Check pipeline status

```bash
drupalorg mr:status <nid> <mr-iid> --format=llm
```

`--format=llm` output includes: MR IID, pipeline status, pipeline ID, and URL.

### Debug pipeline failures

```bash
drupalorg mr:logs <nid> <mr-iid>
```

Prints the trace excerpt for each failed job in the latest pipeline. Use
`--format=json` to get the raw structured data.

---

## Typical Iteration Cycle

```
issue:get-fork  → issue:setup-remote  → issue:checkout
  ↓
mr:list → mr:diff / mr:files → mr:status → mr:logs
  ↓
  edit → git commit → git push
  ↓
mr:status (wait for pipeline) → mr:logs (if failed)
  ↓ (repeat until green)
```

---

## Format Support Summary

| Command | text | json | md | llm |
|---------|------|------|----|-----|
| `issue:get-fork` | ✓ | ✓ | ✓ | ✓ |
| `issue:setup-remote` | ✓ | — | — | — |
| `issue:checkout` | ✓ | — | — | — |
| `mr:list` | ✓ | ✓ | ✓ | ✓ |
| `mr:diff` | ✓ | ✓ | — | — |
| `mr:files` | ✓ | ✓ | — | — |
| `mr:status` | ✓ | ✓ | ✓ | ✓ |
| `mr:logs` | ✓ | ✓ | — | — |
