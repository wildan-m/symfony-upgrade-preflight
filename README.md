# Upgrade Preflight

A command line audit that answers one question before a Composer-managed PHP application is
upgraded: *what, exactly, will refuse the version we are moving to?*

It was built for the Meridian Collections intranet, a Symfony application that catalogues
objects, loans and conservation records across seven regional museum sites. Every upgrade there
happens inside a two-hour Sunday window with no second attempt, so the decision to open that
window has to be made from evidence rather than optimism.

> [!NOTE]
> **Test data only.** The organisation, its packages and the advisories in
> `config/advisories.json`, CVE numbers included, are made up. None of it is real client data.

## What it does

- **Reads the lock file, not the manifest.** `composer.json` records intent; `composer.lock`
  records what is deployed. The audit only trusts the second one.
- **Tests every installed constraint against the target version.** A bundle pinned to
  `~6.3.0` is a hard stop for a move to 6.4; a bundle on `^6.3` is not. The report says which
  is which instead of leaving it to whoever runs the update.
- **Separates production from development.** A dev-only package that refuses the target
  version is a warning, because it never reaches the server. A production package is a blocker.
- **Flags abandoned packages** even when they install cleanly, with the successor the vendor
  named. An abandoned package that works today stops receiving security releases tomorrow.
- **Matches installed versions against a local advisory database**, so the scan runs on a
  staging host with no outbound network access. Critical and high advisories are ranked as
  blockers; the rest are reported without stopping the window.
- **Emits an ordered upgrade sequence** with the irreversible steps marked, so the person
  executing it knows exactly where the point of no return is.
- **Records and verifies snapshot digests**, which turns "we have a backup" into something
  checkable.

## Usage

```bash
composer install

# Audit an application against the target version in the profile.
bin/preflight audit --project=/srv/collections --profile=config/collections-intranet.yaml

# Override the target for a what-if run, and keep the report for the change request.
bin/preflight audit --project=/srv/collections --target=7.0.4 --markdown=var/preflight-7.0.md
```

`audit` exits non-zero when it finds a blocker, so it can gate a deployment pipeline rather
than sit in a log nobody reads.

Snapshot digests are recorded and checked separately:

```bash
bin/preflight snapshot:manifest build \
    --label=pre-6.4 \
    --artefact=var/backup/collections.sql.gz \
    --artefact=var/backup/application.tar.gz \
    --manifest=var/backup/manifest.json

# After the copy has moved to the backup host, before the window opens:
bin/preflight snapshot:manifest verify --manifest=var/backup/manifest.json
```

## Report

```
Upgrade preflight -> 6.4.11

[BLOCKER] meridian/loans-bundle
    Extension does not allow the target version
    Requires symfony/framework-bundle "~6.3.0"; target is 6.4.11.
    -> Check the vendor for a release that widens the constraint, or pin the framework below the target.

[WARNING] vendor/legacy-imagine
    Abandoned package
    Marked abandoned upstream; upstream suggests liip/imagine-bundle.
    -> Abandoned packages stop receiving security releases. Schedule a replacement even if the upgrade succeeds without one.

Planned sequence
    1. [preparation] Snapshot the database and the application directory, then verify the restore path
  ! 5. [staging] Run schema migrations, rebuild the cache, and drain the message queue
```

The Markdown renderer produces the same content as a table plus a numbered sequence, which is
what gets attached to the change request.

## Layout

| Path | Responsibility |
|---|---|
| `src/LockFileReader.php` | Parses `composer.lock` into typed packages, production section winning over dev. |
| `src/CompatibilityAuditor.php` | Evaluates each installed constraint against the target framework version. |
| `src/AdvisoryScanner.php` | Matches installed versions against the local advisory database. |
| `src/UpgradePlanner.php` | Produces the ordered sequence and marks the irreversible steps. |
| `src/BackupManifest.php` | Builds and verifies SHA-256 digests for snapshot artefacts. |
| `src/Report/ConsoleReport.php` | Terminal rendering, loudest finding first. |
| `src/Report/MarkdownReport.php` | Markdown rendering for the change request. |
| `src/Command/` | The `audit` and `snapshot:manifest` console commands. |
| `config/collections-intranet.yaml` | Framework package, target version, advisory path, snapshot artefacts. |
| `config/advisories.json` | Local advisory database, refreshed from the trusted feed. |

## Advisory database

`config/advisories.json` maps a package name to a list of advisories:

```json
{
    "advisories": {
        "twig/twig": [
            {
                "cve": "CVE-2026-31118",
                "title": "Sandbox escape through a chained property accessor",
                "severity": "high",
                "affected_versions": ">=3.0.0,<3.11.1",
                "patched_versions": ">=3.11.1"
            }
        ]
    }
}
```

`affected_versions` and `patched_versions` are ordinary Composer constraints. Refreshing the
file is deliberately left to the operator: the audit must behave identically on a host with no
network, and a scan that silently degrades to "no advisories found" is worse than one that
fails loudly.

## Tests

```bash
composer install
vendor/bin/phpunit
```

The suite covers constraint evaluation (caret follows a minor bump, tilde does not), the
production/dev severity split, abandoned-package reporting, advisory range matching and
severity ranking, and snapshot digest verification against changed and deleted artefacts.

## Requirements

- PHP 8.1 or later
- Composer 2

## License

Proprietary, all rights reserved. The repository is public so the code can be read; using, copying or distributing it needs written permission. See [LICENSE](LICENSE).
