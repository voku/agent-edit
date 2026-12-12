# agent-edit documentation

| Page | Covers |
| --- | --- |
| [Direct edits](direct-edits.md) | `source_edit_plan`: `edit`/`apply -`, anchors, read-time digests, API-change guard, symbol-addressed edits, `undo` |
| [Map plan workflow](map-plans.md) | Applying and verifying an `agent-map` plan, receipt location and labels |
| [Using agent-edit from a coding agent](agent-integration.md) | `--format=json`, dry-run diffs, stable `error.code` / `next_action` table |
| [Capabilities](capabilities.md) | `capabilities` / `instructions`, the Map intersection, executable contracts and per-plan rules |
| [Package API](package-api.md) | `EditEngine`, `ApplyRequest`, host authorization hooks |
| [Receipts, residue and recovery](receipts.md) | `execution.json`, Git-free scope evidence, residue checks, receipt-write failures, crash safety and `recover` |
| [Route benchmark](route-benchmark.md) | How the README benchmark is measured and what it does and does not show |
| [Route experiment](route-experiment.md) | Real-agent runs 1–8 and raw results ([`route-experiment.results.jsonl`](route-experiment.results.jsonl), [`route-experiment.loop.results.jsonl`](route-experiment.loop.results.jsonl)) |
| [Boundaries](boundaries.md) | What agent-edit owns and what it never does |
| [Standalone consumer acceptance](standalone-consumer-acceptance.md) | Installed-package proof without agent-loop or a ticket, with the recorded run |
| [Development](development.md) | `composer ci`, benchmark check, where code lives |

Benchmark source: [`tools/route-benchmark.php`](../tools/route-benchmark.php) and [recorded snapshot](../tools/route-benchmark.expected.json). Release history: [CHANGELOG](../CHANGELOG.md).
