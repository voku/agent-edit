# Receipts, residue and recovery

## Receipt

`execution.json` inside the bundle is an **agent-edit receipt** (`schema_version` 1.0). It binds the plan file hash, Map digest, runner identity and Git-observed `changed_files`, and is what `verify` consumes. It is not owned by `agent-loop`. For a Map plan applied with a nested map root it also records `map_root` (repository-relative), because Git reports `changed_files` relative to the repository root while the plan names paths relative to the map root; `verify` compares them in the plan's frame and refuses a changed file outside that root. The names `execution.json`, `task_id` (the caller-supplied label) and `runner.name` are kept for compatibility with hosts that already read them; `model_input_tokens`/`model_tool_calls` are always `0`.

Hosts read a receipt with `EditReceipt::fromBundle()` rather than decoding `execution.json`. Its paths are in more than one frame: Git-observed `changed_files` are repository-relative, while `planned_changes` and `map_manifest_diff` evidence are relative to the map root. `EditReceipt::repositoryPaths()` returns them all repository-relative.

Without Git the receipt falls back to a Map-scoped observation: before mutating, `agent-edit` stores `map-scope-before.json` (path → sha256 for every Map-indexed file, plus the observed absence of preflight-validated move destinations) in the bundle and the receipt references it only by `scope_evidence` (`source`, `path`, `sha256`) with `changed_files_source: map_manifest_diff`. This records both sides of a file move. `verify` recomputes the manifest and diffs it, so an extra changed *indexed* file outside the plan is an error. It proves only `map_indexed_files`: the result is `status: incomplete` with `scope.status: scope_unproven` (never `passed`, CLI exit code `3`), because a file outside the Map index can change unobserved. With Git the receipt and result are unchanged.

### Residue: Markdown and template mentions

The PHP edit of a `method_rename_plan`, `class_rename_plan`, `method_removal_plan` or `class_removal_plan` is proven by the plan; text that merely mentions the old symbol is not. After the plan-type verifier passes, `verify` re-scans Markdown and Twig / Smarty / Blade files for the old symbol (with agent-map's `NonPhpReferenceScanner`) and adds a `residue` block to `verification-result.json`: `status` (`clear`, `open` or `accepted`), `open` and `historical` counts, `truncated`, `scanned_files` and the first non-historical `references` (path, line, byte range, confidence, matched text). Mentions in changelog-style files (`CHANGELOG`, `UPGRADING`, ...) are counted as `historical` and never block.

While non-historical mentions remain, an otherwise `passed` result is `status: incomplete` (CLI exit code `3`), so a governed close cannot pass on top of stale docs. Two ways forward: fix the mentions with a separate cleanup (for example a coding agent working from the listed references) and re-run `verify`, which re-scans and reports `clear`; or accept them with `--accept-residue=REASON` (`$engine->verify(..., acceptResidue: 'REASON')`), which records the reason in the result as `residue.disposition` and leaves the verdict `passed`. The scan matches text, not types, so `member_name_only` hits (an `->oldName(` in a template) can be unrelated; the confidence says how strong each hit is. Other plan types are unchanged.

An embedding host can exclude generated copies it has proven unchanged from their owning package, such as installed agent skills: `$engine->verify(..., unchangedProjections: ['.claude/skills/review'])` or `new VerifyCommand($root, $engine, ['.claude/skills/review'])`. The paths are repository-relative files or directories; an absolute path, a `..` segment or the repository itself is refused for every plan type, and repeated separators, `.` segments and backslashes are normalized first. With a nested map root they are matched relative to it and still recorded repository-relative; a path outside the map root excludes nothing and is not recorded. Mentions inside them are not residue, because editing such a copy would only make it diverge from its owner. The result records them as `residue.excluded` (count) and `residue.unchanged_projections` (the paths), and the text output names the excluded count. agent-edit cannot prove a copy unchanged itself, so there is no CLI option: a locally edited copy, or any path the host does not pass, is scanned as usual.

### Residue: orphaned `use` imports

A removal or move deletes one declaration; the `use` import that only it needed stays behind, and `apply` never adds edits the plan did not carry. After `method_removal_plan`, `method_move_plan`, `property_removal_plan` or `class_constant_removal_plan`, `verify` therefore lists imports in the edited file whose alias occurred in the deleted text and is no longer referenced (code, comments or docblocks) in an `import_residue` block. While `open`, an otherwise `passed` result is `incomplete` (exit code 3); remove the imports and re-run `verify`, or accept with `--accept-residue=REASON`. Grouped, `function` and `const` imports are not judged.

After an authorized mutation attempt fails, `applyWithReceipt()` first observes the post-rollback working tree and persists a `runner_failed` receipt before rethrowing the original failure. A host authorization refusal still happens before the mutation attempt and writes no receipt.

A refusal that writes no receipt (dry-run preflight refusal such as a `blocked` plan, an unsupported plan type or contract version, a host authorization refusal) leaves **no bundle directory behind**: directories `applyWithReceipt()` created for the attempt are removed again if they are still empty; a bundle directory that already existed, or that holds any file, is never touched. An authorized mutation attempt that fails keeps its `runner_failed` receipt.

**When the receipt itself cannot be written** (unwritable bundle directory, full disk, a blocking path), the apply outcome stays the primary signal and nothing is silent:

| Situation | Behavior |
| --- | --- |
| Source published, receipt write fails | `ReceiptNotPersistedException` (`changedFiles`, `outputDirectory`, previous = the write error). The transaction committed, so this run cannot undo it. No receipt file exists (never a half-written one), so `verify` refuses the bundle and a governed close cannot pass. The bundle keeps its publication journal: once the bundle is writable again, `agent-edit recover` writes the receipt (see [Crash safety and `recover`](#crash-safety-and-recover)). |
| Evidence cannot be written before publication | The publication journal is written before the first source byte changes; if that fails, nothing is published and a `runner_failed` receipt records the attempt, provided that receipt can be written (otherwise as in the next row). |
| Apply failed (rolled back), failure receipt write fails | The original apply failure is rethrown unchanged; the receipt problem never replaces it. |
| Dry run, receipt write fails | The plain write error; nothing was published. |

### Crash safety and `recover`

Before the first source byte changes, under the mutation lock, `applyWithReceipt()` writes `publication-journal.json` into the bundle: for every touched path the digest before and after publication (a move is two paths, a deletion or creation has no digest on one side), a pre-image of every existing file under `before/`, the receipt fields and the pre-publication observation (the `git status` snapshot, or the Map manifest without Git). The journal is removed only after the receipt is persisted and every journaled path is observed in the state the receipt claims. A journal that survives means publication or its evidence did not finish. Every bundle consumer (`apply` reusing the bundle, `verify`, `undo`) refuses such a bundle until `recover` has run.

`agent-edit recover --bundle=PATH [--format=json]` (`EditEngine::recover()`) compares every journaled path with its recorded digests, under the bundle and mutation locks and after the optional host authorization hook:

| Observed state | Result |
| --- | --- |
| Every path has its published bytes | `published`: a `runner_succeeded` receipt is written (unless one already records it). Its `changed_files` are observed again by Git (or the stored Map manifest), never taken from the journal, so `verify` still decides on independent evidence; an unrelated change made since then that Git (or, without Git, the Map manifest) observes makes the scope check fail closed. Without Git a change outside the Map index is not observed, and the result stays `incomplete`. |
| Every path has its original bytes | `not_published`: a `runner_failed` receipt records it. |
| A mix of both, or a file a publisher had moved aside | `rolled_back`: every path is restored from the bundle's pre-images in one transaction (exact recorded bytes), and a `runner_failed` receipt records the rollback. |
| Any path matches neither digest, or lies outside the project through a moved or linked parent directory | `conflict` with `conflict: unexpected_file` (exit code 1): someone else changed it. Nothing is touched and the journal stays; resolve the file by hand and run `recover` again. |
| The bundle already holds a `runner_succeeded` receipt, but the files are not in their published state | `conflict` with `conflict: receipt_claims_publication` (exit code 1): the process died after the receipt was written and the files were changed afterwards. Nothing is touched. Restoring the *original* bytes does not resolve this; put the published bytes back (or remove the receipt deliberately) and run `recover` again. |
| The plan changes no bytes at all | Recorded as published when a success receipt exists, otherwise as `not_published`. |

Publisher temporary files (`*.agent-edit-tx-*`, `*.agent-edit-plan-*`) next to journaled paths are removed in every non-conflict case, but only when they appeared after the journal was written and their bytes are exactly the journaled original or published bytes of that path. A file with a publisher temporary name that already existed when the journal was written is recorded in the journal and never removed or read as a displaced original. A recovered receipt carries a `recovery` block (`attempt`, `state`, `rolled_back`). `attempt` binds it to the journal it resolved. If a recovery completed its rollback but lost its result file, running it again keeps that rollback receipt; a rollback receipt left by an earlier attempt on a reused bundle is never mistaken for the current one. When an existing success receipt is kept, the Map manifest it names is restored from the journal if it was lost; a receipt naming a manifest the journal does not hold stops recovery and keeps the journal. A journal entry for an original file without recorded permission bits is refused, so a restore never falls back to a default mode. Otherwise running `recover` again reports `nothing_to_recover`. Files outside the journal, such as uncommitted work in progress, are never touched. Restored files get their original permission bits back; pre-images in the bundle are written private (`0600`).

The bundle must not contain any path the plan publishes; such a plan is refused before anything is written. A bundle outside the project (any `outputDirectory` `applyWithReceipt()` accepts) can be recovered by its absolute path. `verify` and `undo` hold the bundle lock while they check for a pending journal and read the receipt.

What is and is not promised:

| Failure | Guarantee |
| --- | --- |
| Exception during publication (failed rename, syntax error, changed source) | Rolled back in-process; `runner_failed` receipt; no journal left. |
| Rollback itself incomplete | The journal stays; `recover` finishes the rollback. |
| Receipt cannot be written | The journal stays; `recover` writes the receipt. |
| Process killed (`SIGKILL`, OOM killer) at any point after the journal is written | `recover` reaches a consistent state from the bundle alone. Covered by real-process kill tests at several points of a multi-file publication, for direct edits and Map plans. |
| Process killed before the journal is written | Nothing was published. |
| Power loss or kernel crash | **Not guaranteed.** The journal and pre-images are flushed with `fsync` before they are renamed into place, but directory entries are not synced and filesystems differ in what survives. Treat the working tree as unverified and check it with version control. |
