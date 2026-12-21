---
name: drupalorg-module-search
description: >
  Find Drupal contributed modules by keyword with the same Drupal.org search
  index as core's Project Browser, then check a candidate's maintenance, core
  support and releases and get its composer command. Use when a site needs a
  capability a contrib module might provide, before installing a module from
  memory or writing a custom one.
---

# Drupal module search

`drupalorg project:search` queries Drupal.org's Solr-backed module index, the
backend of core's Project Browser. `drupalorg project:show` describes one module
and its releases. Neither needs an account or a token.

**Be gentle with Drupal.org.** Run one command at a time and wait for it to
finish. Never fire several searches in parallel.

## Before searching, check what already exists

Prefer what the project already has over a new download:

1. **Drupal core.** If core provides the capability, enable the core module
   instead of adding a contrib dependency.
2. **Modules already downloaded.** Check `composer.json`, `web/modules/contrib`
   and `web/modules/custom` for a module that is present but not enabled.

Search only when neither covers the need.

## 1. Search by keyword

```bash
drupalorg project:search cooking recipe --format=llm
```

This is **relevance-ranked keyword search, not semantic search**:

- Pass meaningful terms, such as `commerce paypal checkout`, not a sentence
  such as `a way for customers to pay with PayPal`.
- Several descriptive keywords are fine; the index ranks by relevance, best
  match first.
- If results look off, try different or synonymous keywords. If there are too
  few, loosen the filters with the `--include-*` options rather than adding
  words.

By default the search returns 15 modules with a release for Drupal 10 or newer,
and leaves out modules that are obsolete, unsupported, seeking a new
maintainer, security-revoked, or without releases.

| Option | Effect |
| --- | --- |
| `--sort=<mode>` | `relevance` (default), `usage` (most installed), `newest` or `name` |
| `--min-core=<major>` | Only modules with a release for this core major or newer. Default `10`; `0` for any |
| `--security-covered` | Only modules covered by the security advisory policy |
| `--maintenance-status=<names>` | Only these maintenance statuses, comma-separated. Replaces the default exclusion |
| `--development-status=<names>` | Only these development statuses, comma-separated. Replaces the default exclusion |
| `--include-unmaintained` | Keep unsupported modules and those seeking a new maintainer |
| `--include-obsolete` | Keep obsolete modules |
| `--include-unreleased` | Keep modules that have no releases |
| `--limit=<n>` | Maximum results, 1 to 100. Default 15 |

Maintenance statuses: actively maintained, minimally maintained, seeking
co-maintainer(s), seeking new maintainer, unsupported. Development statuses:
under active development, maintenance fixes only, no further development,
obsolete.

```bash
drupalorg project:search commerce payment --security-covered --sort=usage --format=llm
drupalorg project:search seo --maintenance-status="actively maintained" --format=llm
drupalorg project:search webform --min-core=11 --limit=5 --format=llm
```

Each `<module>` carries its machine name, composer package, active installs,
security coverage, supported core majors (`<core>8-12</core>`), maintenance and
development status, categories, and the full project description, so you can
judge the fit without opening the project page.

## 2. Check a candidate

Carry the machine name from the search into `project:show`:

```bash
drupalorg project:show recipe --format=llm
```

It adds active installs per release branch, the supported branches, the newest
release of each supported branch with its core compatibility (such as
`^10.3 || ^11`) and security coverage, and the
`composer require` command. Check that a supported release's core
compatibility covers the site's Drupal version before recommending it.

Then give the user the composer command, for example
`composer require drupal/recipe`. Composer picks the newest release that suits
the site's core version.

## Choosing between candidates

Prefer modules that:

- are covered by the security advisory policy,
- are actively used (more active installs is a trust signal),
- are actively maintained,
- have a stable release for the site's Drupal version.

When the fit is still unclear, read the project page (`<url>`) and its issue
queue rather than guessing.

## When the search fails

Both commands give up after 30 seconds and exit non-zero with an error. When
that happens, **say that the search failed and stop**. Do not name modules from
memory as if they came from the search: install counts, security coverage and
core support all change, and an unverified recommendation is the failure this
skill exists to prevent. Offer to retry, or point the user at
https://www.drupal.org/project/project_module to search by hand.
