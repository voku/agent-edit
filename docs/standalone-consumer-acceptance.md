# Standalone consumer acceptance

Evidence for [voku/agent-edit#91](https://github.com/voku/agent-edit/issues/91): a fresh Git PHP project that installs only the published `voku/agent-edit` release (and, transitively, `voku/agent-map`) can plan, dry-run, apply and verify a refactoring without `agent-loop`, a ticket, a task or a Contract.

```bash
php tools/standalone-consumer-acceptance.php                 # latest published release from Packagist
php tools/standalone-consumer-acceptance.php --candidate=.   # this checkout, installed as a package copy
```

The script creates the consumer, runs `composer require --dev voku/agent-edit` and then drives only `vendor/bin/agent-map` and `vendor/bin/agent-edit`. It fails on the first unmet expectation. The mutation engine itself is covered by `tests/` and `tools/map-edit-dogfood.php`; this script only adds the installed-package path, which those run from the checkout.

## What it proves

| Scenario | Checks |
| --- | --- |
| `class-rename-without-task` | Structural Map, `class-rename-plan`, dry-run changes no source, apply **without `--task`** writes `.agent-edit/receipts/plan-<first 12 hex of the plan file's sha256>`, the file moves, the cross-file `use` and `new` are rewritten, an unrelated file stays byte-identical, `verify` refuses the stale Map (exit 2) and passes after the rebuild against that receipt and the plan hash it binds. |
| `refusals-leave-source-unchanged` | A plan made stale by a later edit, a `review_required` plan (PHPDoc-only reference) and a `blocked` plan (method rename on a structural-only Map) are all refused with every source file byte-identical. The refused real apply keeps a `runner_failed` receipt that `verify` refuses. |
| `direct-edit-without-map` | With no `.agent-map` directory at all, `agent-edit edit` applies and `verify` passes; no Map is created. |
| `method-rename-explicit-label` | PHPStan-backed cross-file method rename under `--task rename-format`, a label that names no ticket; declaration and caller are both renamed and `verify` passes. |
| every scenario | No `voku/agent-loop` package, no `agent-loop` binary and no `.agent-loop` directory exist in the consumer. |

## Recorded run (2026-12-12, published packages)

agent-edit 0.8.4 (`b80116ef5174`), agent-map 0.26.5 (`0ecccf59122f`), PHPStan 2.4.0, PHP 8.3.6. Every command, its exit code and its wall time:

```text
     [rc=0 0.07s] git init -q . && git add -A && git -c user.email=consumer@example.invalid -c user.name=consumer commit -qm "fresh consumer"
== install
     [rc=0 2.94s] composer require --dev --no-interaction --no-progress 'voku/agent-edit'
     source=published Packagist release
     voku/agent-edit 0.8.4 (b80116ef5174)
     voku/agent-map 0.26.5 (0ecccf59122f)
     PHP 8.3.6
== class-rename-without-task
     [rc=0 0.06s] vendor/bin/agent-map build --root=. --paths=src --backend=structural --out=.agent-map/php-symbols.json
     [rc=0 0.04s] vendor/bin/agent-map class-rename-plan 'Acme\Billing\InvoiceNumber' 'Acme\Billing\InvoiceId' --format=json > rename.plan.json
     [rc=0 0.04s] vendor/bin/agent-edit apply rename.plan.json --dry-run --format=json
     [rc=0 0.05s] vendor/bin/agent-edit apply rename.plan.json --format=json
     [rc=2 0.03s] vendor/bin/agent-edit verify --bundle='<consumer>/.agent-edit/receipts/plan-957c7be83738'
     [rc=0 0.05s] vendor/bin/agent-map build --root=. --paths=src --backend=structural --out=.agent-map/php-symbols.json
     [rc=0 0.03s] vendor/bin/agent-edit verify --bundle='<consumer>/.agent-edit/receipts/plan-957c7be83738' --format=json
     [rc=0 0.04s] php -l src/Billing/InvoiceId.php && php -l src/Shop/Checkout.php
ok   class-rename-without-task (plan-957c7be83738)
== refusals-leave-source-unchanged
     [rc=0 0.04s] vendor/bin/agent-map class-rename-plan 'Acme\Shop\Checkout' 'Acme\Shop\Payment' --format=json > stale.plan.json
     [rc=1 0.03s] vendor/bin/agent-edit apply stale.plan.json --dry-run
     [rc=1 0.04s] vendor/bin/agent-edit apply stale.plan.json
     [rc=0 0.03s] vendor/bin/agent-map build --root=. --paths=src --backend=structural --out=.agent-map/php-symbols.json
     [rc=0 0.04s] vendor/bin/agent-map class-rename-plan 'Acme\Shop\Basket' 'Acme\Shop\Cart' --format=json > review.plan.json
     [rc=1 0.04s] vendor/bin/agent-edit apply review.plan.json
     [rc=1 0.02s] vendor/bin/agent-map rename-plan 'Acme\Shop\Basket::total' sum --format=json > blocked.plan.json
     [rc=1 0.04s] vendor/bin/agent-edit apply blocked.plan.json --task blocked-rename
     [rc=2 0.02s] vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/blocked-rename
ok   refusals-leave-source-unchanged
== direct-edit-without-map
     [rc=0 0.05s] rm -rf .agent-map
     [rc=0 0.06s] vendor/bin/agent-edit edit src/Billing/InvoiceId.php --find 'INV-%06d' --replace 'INV-%08d' --format=json
     [rc=0 0.03s] vendor/bin/agent-edit verify --bundle='<consumer>/.agent-edit/receipts/plan-0894d159c8be'
ok   direct-edit-without-map
== method-rename-explicit-label
     [rc=0 0.26s] composer require --dev --no-interaction --no-progress 'phpstan/phpstan:2.4.0'
     [rc=0 1.12s] vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json
     [rc=0 0.04s] vendor/bin/agent-map rename-plan 'Acme\Billing\InvoiceId::format' render --format=json > method.plan.json
     [rc=0 0.04s] vendor/bin/agent-edit apply method.plan.json --dry-run --task rename-format
     [rc=0 0.05s] vendor/bin/agent-edit apply method.plan.json --task rename-format
     [rc=0 1.01s] vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json
     [rc=0 0.03s] vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/rename-format
ok   method-rename-explicit-label
== summary
     29 commands, 6.31s total; 24 agent-map/agent-edit invocations, 2.95s
     no agent-loop package, binary or state directory; no task, card or Contract was created
```

`<consumer>` is the temporary project directory. The receipt label differs between runs because the plan binds the consumer's `composer.lock` digest. In that sandbox PHPStan was installed from a local clone of its 2.4.0 tag (`--phpstan-path`), because the network proxy refused the dist archive; the packages under test came from Packagist.

Two gaps showed up while following only the installed CLI, and are fixed after 0.8.4:

- The text output of a real Map-plan `apply` named no next step (the JSON output already carried `next_action`). It now ends with `- next: refresh the Map, then verify --bundle=<bundle>`.
- `agent-edit instructions` did not say that `--task` is only a receipt label. Rule 3 now states that no ticket, task or workflow state is needed and that `BUNDLE` is the path `apply` printed.

A third finding is outside the scenarios above: a Map plan applied with a nested `--map-root` inside a Git repository could never verify in 0.8.4. See the changelog.

## What it does not prove

Verification proves structural postconditions, not behaviour or authorization. The script measures the tools, not a coding agent: whether a host discovers and chooses these commands is a separate question ([voku/agent-loop#1699](https://github.com/voku/agent-loop/issues/1699)).
