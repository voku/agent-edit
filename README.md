# agent-edit

**Your coding agent should not be able to half-apply an edit, write over a file that changed under it, or say "done" without proof. `agent-edit` applies an edit plan only after re-proving it against the current bytes, publishes it in one transaction, and verifies the result. It never calls a model.**

You get:

- **Refusals instead of guesses.** Every source hash, byte range, anchor and plan provenance is revalidated before writing; a stale, ambiguous, blocked or API-breaking plan is refused with a stable `error.code` and the one legal `next_action`, and nothing is changed.
- **All or nothing.** Rewritten PHP is parsed and `php -l` checked before publication, every file is restored on any failure, and `recover` brings an interrupted publication to a consistent state from the bundle alone, covered by real-process kill tests.
- **"Done" needs evidence.** `verify` re-proves the published digests and the Git-observed changed files, and reports `incomplete` (exit code 3), not `passed`, while a rename or removal of a [supported plan type](docs/receipts.md#residue-markdown-and-template-mentions) leaves old-symbol mentions in Markdown/templates or orphaned imports behind, and when scope cannot be proven without Git.

> Part of [Agent Loop](https://github.com/voku/agent-loop) — a deterministic, local-first workflow for coding agents: approved Contracts, explicit next actions, evidence before "done". This package owns plan validation, transactional publication, receipts and verification.

## Quickstart

```bash
composer require --dev voku/agent-edit
```

Requires PHP 8.3 or newer. `voku/agent-map` is installed as a dependency (`vendor/bin/agent-map`). Most Map plans (method, parameter, property and function renames, every removal, method move/copy/scaffold) need a PHPStan-backed Map, so install `phpstan/phpstan` for them; `vendor/bin/agent-map plan-capabilities` lists which backend each plan needs. Direct edits, class rename/move, class-constant rename and class scaffold work without PHPStan.

A quick local fix needs no Map. Preview it, apply it, verify it (run inside a Git repository):

```bash
vendor/bin/agent-edit edit src/Calc.php --find='return $a - $b;' --replace='return $a + $b;' --dry-run --diff
vendor/bin/agent-edit edit src/Calc.php --find='return $a - $b;' --replace='return $a + $b;' --task fix-add
vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/fix-add
```

```text
Direct edit bundle: .agent-edit/receipts/fix-add
- plan: source_edit_plan
- target: edit:src/Calc.php
- status: runner_succeeded
- execution: .agent-edit/receipts/fix-add/execution.json
- files: src/Calc.php
- verify: vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/fix-add
- undo: vendor/bin/agent-edit undo --bundle=.agent-edit/receipts/fix-add

Direct edit verification: passed
- bundle: .agent-edit/receipts/fix-add
- plan: source_edit_plan@1.0
- target: edit:src/Calc.php
- result: .agent-edit/receipts/fix-add/verification-result.json
```

A change that reaches other files goes through an `agent-map` plan. A class rename works on a structural-only Map (no PHPStan):

```bash
vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json
vendor/bin/agent-map class-rename-plan 'Calc' Calculator --format=json > plan.json   # "status": "safe"
vendor/bin/agent-edit apply plan.json --task rename-calc                           # renames the class and moves src/Calc.php to src/Calculator.php
vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json   # refresh the map
vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/rename-calc             # Refactor verification: passed, residue: clear
```

Output abbreviated from real runs (bundle paths shortened to be relative). Add `.agent-edit/` and `.agent-map/` to `.gitignore`.

## How it works

```text
agent-map   = observe + plan
agent-edit  = validate + mutate + verify
agent-loop  = authorize + orchestrate
```

A plan, produced by `agent-map` or authored by the caller, is evidence, never authority. Pick the route by how far the change reaches:

| Change | Use |
| --- | --- |
| Body fix, config/doc text, new file, private-method change | `source_edit_plan` (`edit` / `apply -`), with `replace_body`, `insert_member`, `add_use` ... for PHP |
| Rename, move or remove a class/method/property/constant | the matching `agent-map` plan, then `apply` |
| Signature change whose callers you checked yourself | `source_edit_plan` with `allow_signature_change` |

`apply` writes a receipt bundle (default `.agent-edit/receipts/<label>`) and `verify` adds its verdict to it; for `source_edit_plan` bundles, `undo` restores the recorded pre-images only while every file still has the bytes the edit published. Power loss or a kernel crash is **not** covered; see [what is and is not promised](docs/receipts.md#crash-safety-and-recover).

## Route benchmark

`php tools/route-benchmark.php` runs the same tasks through each route a coding agent can take, compares every result with a hand-written expected tree and executes it; CI runs it with `--check`, which fails when any number below changes. Routes: **map+edit** (agent-map plan applied by agent-edit), **direct** (`source_edit_plan`), **native-ideal** (a simulated exact-replace editor that makes no mistakes) and **native-naive** (replace `->total()` in every file that contains it).

<!-- route-benchmark:begin (generated by tools/route-benchmark.php --write) -->
| Task | Route | Correct | Unrelated files changed | Discovery calls | Bytes read | Bytes authored | Tool calls (per edit / batched) |
| --- | --- | --- | ---: | ---: | ---: | ---: | ---: |
| rename `Invoice::total()` (3 call sites, 3 files) | native-ideal | yes | 0 | 1 | 1,637 | 508 | 9 / 8 |
|  | native-naive | no (runtime error) | 1 | 1 | 1,637 | 143 | 10 / 9 |
|  | map+edit | yes | 0 | 1 | 709 | 107 | 3 / 3 |
| change one method body | native-ideal | yes | 0 | 0 | 650 | 136 | 2 / 2 |
|  | direct | yes | 0 | 0 | 1,134 | 305 | 2 / 2 |
| remove an unused private method | native-ideal | yes | 0 | 1 | 667 | 172 | 3 / 3 |
|  | direct | yes | 0 | 0 | 1,136 | 217 | 2 / 2 |
|  | map+edit | yes | 0 | 1 | 662 | 110 | 3 / 3 |
<!-- route-benchmark:end -->

- **Cross-file rename: Map + Edit.** 79 % fewer authored bytes and 57 % fewer read bytes than the line-based native-ideal editor, and 3 tool calls instead of 8, even when the native editor batches its edits per file. The plausible native shortcut rewrote the unrelated `Cart::total()` calls and broke the code.
- **Local body change: native editing is cheaper.** Use a direct plan here for its guarantees (receipt, `undo`, API guard, read-time digest), not for cost.

These are lower bounds for the mechanical part of each route, not agent productivity: no model behaviour is measured. In the real-agent [route experiment](docs/route-experiment.md), every arm was equally correct except where project knowledge decided the outcome. Columns, traps and all findings: [docs/route-benchmark.md](docs/route-benchmark.md).

## Documentation

| I want to… | Read |
| --- | --- |
| Fix code without building a Map, or edit a PHP symbol by name | [Direct edits](docs/direct-edits.md) |
| Apply a rename, move or removal planned by `agent-map` | [Map plan workflow](docs/map-plans.md) |
| Call it from an agent: JSON output, `error.code`, `next_action` | [Using agent-edit from a coding agent](docs/agent-integration.md) |
| Know which plans are executable and what to put in an agent's context | [Capabilities](docs/capabilities.md) |
| Embed it in PHP (`EditEngine`, `ApplyRequest`) | [Package API](docs/package-api.md) |
| Understand receipts, residue checks, crash safety and `recover` | [Receipts, residue and recovery](docs/receipts.md) |
| See how the route benchmark is measured and what it does not show | [Route benchmark](docs/route-benchmark.md) |
| Read whether real agents gained anything from these tools | [Route experiment](docs/route-experiment.md) |
| Know what agent-edit does not own | [Boundaries](docs/boundaries.md) |
| See what changed in each release | [CHANGELOG](CHANGELOG.md) |

In the terminal: `vendor/bin/agent-edit --help`, `agent-edit schema` (plan JSON Schema), `agent-edit instructions --format=text`. All pages: [docs/README.md](docs/README.md).

## Part of the Agent Loop toolchain

Each package owns one concern and can be used on its own. [`voku/agent-loop`](https://github.com/voku/agent-loop) composes them into one governed workflow.

| Package | Owns |
| --- | --- |
| [agent-loop](https://github.com/voku/agent-loop) | Task Contracts, lifecycle, next actions, validation and review gates |
| [agent-kanban](https://github.com/voku/agent-kanban) | Git-native Markdown board and card semantics |
| [agent-session](https://github.com/voku/agent-session) | Per-task working memory, decisions and checkpoints |
| [agent-map](https://github.com/voku/agent-map) | Read-only repository symbol maps and typed edit plans |
| **[agent-edit](https://github.com/voku/agent-edit)** | Transactional, verified application of edit plans |
| [agent-graph](https://github.com/voku/agent-graph) | Deterministic SQLite graph index and runtime |
| [agent-recall-compiler](https://github.com/voku/agent-recall-compiler) | Bounded task context (Recall) and prompt recipes |
| [agent-learning](https://github.com/voku/agent-learning) | Reviewable findings, proposals and durable guidance |
| [agent-skills](https://github.com/voku/agent-skills) | Portable engineering skills for coding agents |
| [agent-ui](https://github.com/voku/agent-ui) | Local server-rendered control plane for humans |
| [agent-decision](https://github.com/voku/agent-decision) | Experimental bounded, advisory-only decision helper |
| [agent-dotfiles](https://github.com/voku/agent-dotfiles) | Shell dotfiles for non-interactive agent shells |

## Development

```bash
composer install
composer ci                              # composer validate --strict, PHPUnit, PHPStan
php tools/route-benchmark.php --check    # benchmark rows and the README table above must match the snapshot
```

Tests that need a `+phpstan` Map require `phpstan/phpstan` to be installed. Source layout: [docs/development.md](docs/development.md).

## License

MIT, see [LICENSE](LICENSE).
