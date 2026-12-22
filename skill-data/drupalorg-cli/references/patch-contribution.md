# Patch-Based Contribution Workflow

Classic patch contribution flow for Drupal.org issues that still use file
attachments (as opposed to GitLab merge requests).

Patches fall under Drupal.org's
[AI contribution policy](https://www.drupal.org/docs/develop/issues/issue-procedures-and-etiquette/policy-on-the-use-of-ai-when-contributing-to-drupal)
the same as merge requests. See `ai-contribution-policy.md` in this directory.

---

## Prepare a Patch

Match the project's commit style (`git log --oneline -5`). The
[Drupal.org format](https://www.drupal.org/docs/develop/git/git-for-drupal-project-maintainers/the-format-of-the-git-commit-message)
is `<type>: #<nid> <summary>`, where `<type>` is `fix`, `feat`, `docs`, `test`,
`refactor`, `perf`, `ci`, `task`, or `revert`.

```bash
# 1. Fetch the issue and its comments; read prior attempts before writing code
drupalorg issue:show <nid> --with-comments --format=llm

# 2. Create a local branch named after the issue
drupalorg issue:branch <nid>
#    Creates: <nid>-short-issue-title (based on issue title)

# 3. Make your code changes, then stage and commit
git add -p
git commit -m "<type>: #<nid> <short description>"

# 4. Run the project's local checks (phpcs, phpunit) and fix failures

# 5. Generate the patch (diffs against the upstream tracking branch)
drupalorg issue:patch [nid]
#    Writes: <cleanTitle>-<nid>-<commentCount+1>.patch to the git repo root

# 6. Upload the patch file to the issue on drupal.org
```

The comment that carries the patch is written by the user in their own words.
When AI generated entire functions, classes, scaffolding, or long documentation
blocks in the patch, draft a disclosure line for the end of that comment:

```
AI-Generated: Yes (Claude Code drafted <what>; I reviewed and tested it).
```

`issue:patch` auto-detects the NID from the branch name when run without an
argument, so omitting `[nid]` is the typical usage.

---

## Generate an Interdiff for a Re-Roll

When you revise a patch after reviewer feedback, upload an interdiff alongside
the new patch so reviewers can see what changed between versions.

```bash
# 1. Commit your updated changes on the issue branch
git add -p
git commit -m "<type>: #<nid> Address review feedback"

# 2. Generate the interdiff (compares the two latest commits on the branch)
drupalorg issue:interdiff [nid]
#    Writes: interdiff-<nid>-<lastPatchComment>-<commentCount+1>.txt to the git repo root

# 3. Generate the updated patch
drupalorg issue:patch [nid]

# 4. Upload both files to the issue
```

---

## Test a Patch from an Issue

```bash
# Download and apply the latest patch attached to the issue
drupalorg issue:apply <nid>
#    Fetches the most recent .patch file and applies it via `git apply`

# Run the project's test suite to verify
```

---

## Investigate a Bug Before Patching

```bash
# 1. Fetch the full issue (richest context for agents)
drupalorg issue:show <nid> --format=llm
#    Output includes: title, status, priority, contributors,
#    change records, issue summary, and file attachments.

# 2. Apply the latest patch to test the reported behaviour locally
drupalorg issue:apply <nid>
```

---

## Error Reference

| Error | Cause | Recovery |
|-------|-------|----------|
| `No patch found on issue` | Issue has no file attachments | Confirm files exist via `issue:show --format=llm` |
| `No branch configured` | Run outside a git repo or tracking branch missing | Run `issue:branch <nid>` first |
| `patch does not apply` | Patch is stale against current codebase | Re-roll: update your branch to current HEAD, re-apply manually, then `issue:patch` |
