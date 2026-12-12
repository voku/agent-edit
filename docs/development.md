# Development

```bash
composer install
composer ci                              # composer validate --strict, PHPUnit, PHPStan
php tools/route-benchmark.php --check    # benchmark rows and the README table must match the snapshot
```

Tests that need a `+phpstan` Map require `phpstan/phpstan` to be installed. CI also runs `php tools/map-edit-dogfood.php`. `php tools/standalone-consumer-acceptance.php` proves the installed-package path in a fresh consumer without agent-loop: see [Standalone consumer acceptance](standalone-consumer-acceptance.md).

## Where to work in this repository

`agent-edit` applies caller-provided or Map-produced plans, not model-invented refactorings. The implementation responsibilities are separated here:

| Concern | Source of truth |
| --- | --- |
| Plan parsing and validation | [`src/Plan/`](../src/Plan/) and [`src/Capability/`](../src/Capability/) |
| Staging and transactional publication | [`src/Apply/`](../src/Apply/) and [`src/EditEngine.php`](../src/EditEngine.php) |
| What a dry run shows | [`src/Preview/`](../src/Preview/) and [`src/Cli/`](../src/Cli/) |
| Receipts and deterministic verification | [`src/Receipt/`](../src/Receipt/) and [`src/Verify/`](../src/Verify/) |
| Executable regression coverage | [`tests/`](../tests/) and [`composer.json`](../composer.json) |

The apply/verify result is not a Contract approval and does not create a Git commit, push or PR.

## Releases

Releases are marker-driven: `.github/workflows/release-tag.yml` tags `.release/<version>.json`'s `target_sha` once the marker reaches `main`. The target must contain the version's `CHANGELOG.md` section and may differ from `main` only in `.release/*.json`. Existing tags are immutable.

A release can ship in the pull request that makes it. Commit the change with its `## <version> - <date>` CHANGELOG section first, then add a second commit with `.release/<version>.json` naming that first commit, and merge with a merge commit. If other work reaches `main` before the merge, the workflow refuses to tag and says so; point a follow-up marker at the new `main` commit instead.
