# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## 0.9.3 - 2027-01-02

### Fixed

- A refused edit names the right line as the closest one in a file with letters such as "Å" and "х", and shows them whole.
  It took one byte of them for a line break.

## 0.9.2 - 2027-01-02

### Added

- `agent-edit --version` prints the installed version.

### Fixed

- Without a `git` program on `PATH`, `apply` and `edit` no longer print PHP warnings, and `verify` of a direct edit says that git was not found instead of "no Git working tree".
- The `verify` and `undo` commands printed after a direct edit name the program as it was called (for example `vendor/bin/agent-edit`), so they run as printed.

## 0.9.1 - 2027-01-01

### Added

- `function_rename_plan` is applied and verified for a function of another language too, as agent-map plans it from 0.26.38 on for Blood, TypeScript and JavaScript. Such a plan needs no PHPStan map, and its files are not given to the syntax check of PHP. It cannot edit a PHP file. `capabilities` marks the contract with `other_languages`.

## 0.9.0 - 2026-12-28

### Changed

- **Breaking:** requires `voku/agent-map` `^0.26.15` (was `^0.20.0` up to `^0.26.0`). With old versions some method renames were blocked, and scaffolded or copied methods could get the wrong line endings. Only if your project pins an older agent-map: update it first.

## 0.8.9 - 2026-12-22

### Changed

- Require `voku/simple-php-code-parser ^0.22.17`, which is faster and reports every syntax error. agent-edit itself behaves as before.

## 0.8.8 - 2026-12-20

### Fixed

- Direct text replacements now preserve the supplied bytes when an LF anchor matches a CRLF file, preventing silent changes to string literals and other meaningful line breaks. Supply CRLF in the replacement when desired.
- Symbol-addressed edits preserve authored line breaks inside multiline PHP literals, so adapting code to a file's line endings cannot change string values. Disabling reindentation now keeps the authored code bytes.
- Preserve local binding and exit evidence when a Map index is used from a relocated checkout, avoiding false stale-plan errors and incorrect verification digests.

## 0.8.7 - 2026-12-18

### Fixed

- The Composer dist archive no longer ships development files: `.gitattributes` marks `.claude/`, `.github/`, `.release/`, `docs/`, `tests/`, `tools/`, `AGENTS.md`, `phpstan.neon.dist`, `phpunit.xml`, `renovate.json`, `.gitignore` and `.gitattributes` as `export-ignore`. The package keeps `src/`, `bin/agent-edit`, `composer.json`, `README.md`, `CHANGELOG.md` and `LICENSE`; nothing at runtime reads the excluded paths.
- The tag workflow matches the release's CHANGELOG section in-shell instead of piping `git show` into `grep -q`. Under `pipefail` that pipe fails with SIGPIPE once the CHANGELOG outgrows the pipe buffer (about 64 KB; this one is 44 KB), so a present section would be reported as missing. agent-map and agent-loop already carry this fix.

## 0.8.6 - 2026-12-12

### Added

- `EditReceipt::fromBundle($bundleDirectory)` reads a persisted receipt as a typed `EditReceipt`, so hosts need not decode `execution.json` themselves. It fails closed, like `verify`, on a bundle with an unfinished publication (`recovery_required`: run `recover` first), a missing or unreadable receipt, an unsupported `schema_version` or `changed_files_source`, a present field of the wrong type, and a path that is absolute or contains `.`/`..` segments.
- `EditReceipt::repositoryPaths()` lists the repository-relative files a receipt names: the observed `changed_files` of an apply and the `planned_changes` (including a move's `final_path`) of a dry run. Under a nested map root, map-root-relative paths (dry-run plans and `map_manifest_diff` evidence) get the `map_root` prefix; Git-observed paths are already repository-relative.
- `EditReceipt` carries `mapRoot` and `changedFilesSource`, also on the receipt `applyWithReceipt()` returns.

## 0.8.5 - 2026-12-12

### Added

- `tools/standalone-consumer-acceptance.php` installs agent-edit into a fresh Git project through Composer and proves the ticket-free path with the installed binaries only: structural class rename without `--task`, PHPStan-backed method rename under a plain label, Map-free direct edit, and stale / `review_required` / `blocked` refusals that change no source. No agent-loop package or state is present. The recorded run against the published 0.8.4 is in `docs/standalone-consumer-acceptance.md` (#91). CI runs it against the checkout installed as a package.
- The text output of `agent-edit apply` names the next step: `- next: apply the same plan without --dry-run` after a dry run (for a plan read from stdin, the plan file staged in the bundle, since the same bytes on stdin would name the existing bundle), and `- next: refresh the Map, then verify --bundle=<bundle>` after a real Map-plan apply. The first line is unchanged, so hosts that read the bundle path from it are unaffected.
- `agent-edit instructions` states that `--task` only names the receipt bundle and that no ticket, task or workflow state is needed.

### Fixed

- A Map plan applied with a nested `--map-root` inside a Git repository can be verified. Git reports `changed_files` relative to the repository root while the plan names paths relative to the map root, so `verify` always failed with "changed_files do not exactly match plan scope". The receipt now records the nested root as `map_root` and the verifiers compare in the plan's frame; a changed file outside the map root fails closed, and `verify` refuses a `--map-root` other than the recorded one. Receipts without a nested map root are unchanged.
- `unchangedProjections` (#94):
  - the paths are validated before the verifier is chosen, so an absolute or escaping path is refused for a direct-edit bundle too; the earlier verdict is removed first, so a refused call leaves no `passed` result behind;
  - repeated separators, `.` segments and backslashes are normalized before matching, so `.claude//skills/review` excludes the same files as `.claude/skills/review`; a path that names the repository itself is refused;
  - with a nested map root, `residue.unchanged_projections` records the repository-relative paths that applied instead of map-root-relative ones.

## 0.8.4 - 2026-12-11

### Added

- `EditEngine::verify()` and the `VerifyCommand` constructor accept `unchangedProjections`: repository-relative generated copies, such as installed agent skills, that the embedding host proved unchanged from their owning package. Residue mentions inside them no longer make verify `incomplete`; the result records them as `residue.excluded` and `residue.unchanged_projections`. Without this, an unrelated example in an installed skill blocked a consumer's rename (voku/agent-loop#1710). There is no CLI option, because only the host can prove a copy unchanged; locally edited copies and project docs are still scanned.

### Fixed

- `composer ci` passes again with PHPStan 2.4.0: a null check in `PublicationJournal::observe()` that an earlier match arm already made always true is removed (`notIdentical.alwaysTrue`). Behaviour is unchanged.

## 0.8.3 - 2026-12-01

### Changed

- Accept `voku/agent-map` `^0.26.0` (`--if-exists`, `--with-search`, `--backend=existing`).

## 0.8.2 - 2026-11-22

### Changed

- Accept `voku/agent-map` `^0.25.0` (opt-in TypeScript/JavaScript declarations; PHP-only maps are unchanged). CI and the real-refactoring dogfood now require the installed agent-map to be at least 0.25.0.

### Development

- Route experiment Run 2: 12 in-session runs on two harder cases, `hierarchy-rename` (generated interface hierarchy with same-line unrelated methods) and `recall-collect-rename` (25 files of real code). All correct, all native, no tool call in any arm; guidance cost about 4% more tokens. Results and the follow-up list are in `docs/route-experiment.md`.
- The route experiment kit pins agent-map 0.24.1, which fixes the three agent-map follow-ups from Run 2 (nullsafe calls, first-class callables, anonymous implementations).
- Route experiment Run 8, the learning loop (`loop.py`, `fixtures/loop_rename.py`): a required step that records durable rules in `MEMORY.md` and as ItpContext `#[Rule]` carried a reviewer's policy to the next, independent agent: 3/3 follow-up tasks correct, against 0/3 without that step, even though the code already showed an example of the convention.
- Route experiment Run 7: `stale-rename` repeated with a writer that fires only after the agent opens `Cart.php` (grade requires that order) and independent runtime copies. All 6 agents survived a real stale read natively and reported the concurrent method.
- Route experiment Run 6: `policy-rename` (a rename that by project policy keeps a deprecated alias; only `MEMORY.md` and an ItpContext rule say so). Context arms 4/4 correct, arms without context 0/4, with or without tools. First correctness difference in the experiment, and it comes from project context, not from the editing tools.
- Route experiment Run 5: context arms D (tools + guidance + context) and E (native + context) on `context-rename` (gateway dispatch by a configured name, invisible to agent-map). All 8 correct and native, including the arms without context, because the reference is found by reading; context agents cited `MEMORY.md` or the ItpContext rule.
- `prepare.py` arms D and E install `MEMORY.md`, ItpContext rules and the itp-context CLI (`--itp-context`, calls logged) in the workspace; new cases `context-rename` and `policy-rename` with their oracles and calibration.
- Route experiment Run 4: 10 in-session runs. With the tool runtime moved into the workspace, 4/4 `scale-rename` agents used Map + Edit (both unprompted B runs included; 0/4 in Run 3), equally correct but with 2–3× the tool calls and more time. The new `stale-rename` case (a concurrent writer adds a family call mid-run) was handled by all 6 agents natively; its writer fired on a directory listing, so the stale-read result is superseded by Run 7. The Map + Edit route refused its stale plan as designed.
- `prepare.py --tools-runtime` copies the runtime into `tools/route-tools/runtime` with relative wrappers and an in-workspace call log; `grade.py` reports whether the copy changed. New `stale-rename` case with `fixtures/stale_writer.py` and calibration of stale overwrite and missed concurrent call.
- Route experiment Run 3: 6 in-session runs of the new `scale-rename` case (241 sites in 110 of 132 generated files, receivers typed only through neutral navigator methods). All correct; no Map + Edit use. Agents applied the edits in bulk; four of six reported writing their own throwaway resolver script. Guidance cost about 4% more tokens. In-session tool wrappers that point outside the workspace are recorded as a confound against tool use.
- New token-level oracle (`oracles/token-rename.php`), generated fixture source type, calibration of the hierarchy native shortcut, and PHPStan in the vendor shim.

## 0.8.1 - 2026-11-19

### Fixed

- An interface or overridden method rename planned by agent-map can be applied. `method_rename_plan` edits are bound to members of the plan's `family` (the declaration, every implementation and override, and calls typed by any of them), but the decoder accepted family-bound edits only for parameter renames, so every safe family plan was refused with "not bound to the declared target identity". The family must contain the target, and every member must share the target's method name; edits bound outside it are still refused. A plan without `family` keeps the single-target check.

### Development

- Route experiment Run 1: 12 in-session runs (4 cases × arms A/B/C, one repetition each), results in `docs/route-experiment.md` and `docs/route-experiment.results.jsonl`.
  - **Correctness:** all 12 correct with no unintended changes, a ceiling effect.
  - **Arm B:** with the tools installed but unmentioned, no run used them.
  - **Arm C:** with guidance, the only use was a direct `agent-edit edit` on the local body change, where native editing is cheaper. No run used agent-map. Guidance added about 3% tokens.
  - **Takeaway:** no evidence yet for routing or more guidance. The next run needs tasks where native editing fails.
- `prepare.py` gains `--tools-runtime`, which wraps one prepared runtime and logs every agent call to `tool-calls.log` outside the workspace, and `--vendor-shim`, which gives a case a working `vendor/` without Composer. The suite is graded against the baseline's own recorded failures.
- `prepare.py` now copies git cases with `read-tree`/`checkout-index`. `git archive` dropped export-ignored tests and `phpunit.xml`, so the Recall suite never ran.
- `prepare.py` computes the case digest before any shim, so the digest matches across arms.
- Arm C guidance is generated without going through the logging wrapper.

## 0.8.0 - 2026-11-19

### Changed

- Accept `voku/agent-map` `^0.24.0` as well. CI now requires an installed agent-map >=0.24.0, which indexes `.phtml` templates and keeps same-line calls apart in rename plans; the route benchmark depends on the latter.

### Added

- Route benchmark (`tools/route-benchmark.php`, run in CI with `--check`). It covers a cross-file method rename, a body change and a method removal, each through every route that fits it: a perfect native exact-string editor whose edits are really applied, a plausible native shortcut, a direct `source_edit_plan`, and an agent-map plan applied by agent-edit. It reports correctness, unrelated changes, discovery calls, bytes read and authored, and tool calls, both per edit and batched per file. `--check` compares every number with `tools/route-benchmark.expected.json` and the generated README table; `--write` records a reviewed change.
  - **Rename:** Map + Edit authors 79 % fewer bytes than a perfect native editor, in 3 tool calls instead of 8, and the shortcut breaks the code.
  - **Body change:** native editing is cheaper.
  - **Removal:** Map + Edit authors the fewest bytes, but a direct plan authors more than native editing.
  - **Limits:** results and limits (no model behaviour measured) are in the README. The run found that same-line calls blocked Map rename plans, which agent-map 0.24.0 fixes.
- Real-agent route experiment kit (`tools/route-experiment/`, design in `docs/route-experiment.md`). It has three arms on identical task text and case source:
  - **A:** native tools only;
  - **B:** agent-edit and agent-map installed, with no mention;
  - **C:** the same, plus a guidance section of about 3 KB.

  The four cases are an adversarial rename and removal, a local business-logic change, and a rename on real agent-recall-compiler code. Hidden oracles grade first-pass correctness, unintended changes, the route the agent chose, retries, tokens, cost per success and instruction overhead. Runs reuse agent-loop's `run-arm.sh`, so agent-edit makes no model calls. CI calibrates the kit without a model: untouched incorrect, reference correct, stray file and native shortcut detected. No run exists yet (no model credential in this environment); the results are reported as NOT_RUN.
- Read-time digests for direct edits. A host can require `expected_source_sha256` on every edit of an existing file (`ApplyRequest::$requireSourceHashes`, `--require-source-hash` on `apply`/`edit`, or `AGENT_EDIT_REQUIRE_SOURCE_HASH=1`); an edit without one is refused before anything is resolved or written, with the new failure code `source_hash_required` (`next_action: add_source_hash`). New files are exempt and standalone use is unchanged. The generated instructions tell agents to pass the digest they read, which `agent-map context` already provides as `source_sha256` on every slice.
- `agent-edit instructions --format=text`: the same six rules and plan commands as the JSON form in about a sixth of the size (2.9 KB instead of 16 KB with all 16 plans), meant for a coding agent's context. The JSON and TOON forms keep the machine-readable capability data for hosts. A test keeps the text form under 3,200 bytes and in sync with the JSON rules and plans; the README records the measured size of each form.

## 0.7.0 - 2026-11-19

### Added

- Write-ahead publication journal and `agent-edit recover --bundle=PATH` (`EditEngine::recover()`). Before the first source byte changes, `applyWithReceipt()` writes `publication-journal.json` (per touched path: digest before and after, pre-image under `before/`, receipt fields, pre-publication observation) and removes it once the receipt is persisted and the tree matches it. A surviving journal (lost receipt, incomplete rollback, killed process) is resolved by `recover`: `published` writes the receipt with changed files observed again by Git or the Map manifest, `not_published` records the failure, `rolled_back` restores every path from the pre-images, and `conflict` (a file matches neither digest) touches nothing. `apply`, `verify` and `undo` refuse a bundle with a pending journal. Recovered receipts carry a `recovery` block; normal receipts are unchanged.
- Recovery safeguards: a `conflict` names its reason (`unexpected_file`, or `receipt_claims_publication` when a success receipt exists but the files are not published); paths whose bytes a plan does not change are neutral; journal entries are validated (canonical unique paths, explicit digests, bound pre-images) before anything is classified or written; only publisher temporary files that appeared after the journal was written and carry this publication's bytes are removed (temporary-named files that already existed are recorded and never removed or taken as a displaced original); paths whose parent resolves outside the project are a conflict; restored files get their recorded original permission bits, also when the file exists with a widened mode; pre-images are written `0600`; a lost Map manifest is restored from the journal, also when an existing success receipt is kept (a receipt naming a manifest the journal does not hold stops recovery); a rollback a previous recovery completed stays recorded on retry, bound to its journal by an `attempt` id so a reused bundle's older rollback receipt never counts; an original file journaled without permission bits is refused; a bundle outside the project is recoverable by its absolute path.
- Direct edits journal and publish one under-lock preparation, so a concurrent change rolls the publication back instead of diverging from its journal. A bundle that contains a published path is refused before anything is written. `verify` and `undo` hold the bundle lock while they check for a pending journal and read the receipt. The working-tree observation stores raw Git path bytes reversibly, so a non-UTF-8 file name cannot break journaling.
- Failure code `recovery_required` (`next_action: recover_bundle`) for a lost receipt (`ReceiptNotPersistedException` is now a coded failure with `changed_files` and `output_directory` details), for an apply whose rollback could not complete (also when its failure receipt cannot be written either), for a successful apply whose journal could not be settled, and for any command given a bundle with a pending journal. The generated agent instructions say to run `recover` instead of re-applying.

### Fixed

- A receipt that could not be written after publication left the working tree changed with no way back but version control. The publication journal now keeps everything needed to write the receipt or roll back.
- Observed `changed_files` no longer include files inside the receipt bundle itself, which the journal and pre-images would otherwise add when the bundle directory is not ignored by Git.

### Documentation

- README: crash-safety guarantees per failure mode (exception, incomplete rollback, lost receipt, killed process, power loss) and the `recover` states.

## 0.6.4 - 2026-11-19

### Changed

- Accept `voku/agent-map` `^0.20.0 || ^0.21.0 || ^0.22.0 || ^0.23.0`, so installs can resolve agent-map 0.23.0 (adds pluggable template dialects and the experimental Smarty 5 evidence API; no plan contract changes). CI now requires an installed agent-map >=0.23.0, so the suite, PHPStan and the dogfood jobs run against it.

## 0.6.3 - 2026-11-19

### Fixed

- A direct edit of a PHP file whose original source does not parse is no longer treated as "no API change". `SignatureGuard::compare()` returns a three-state `SignatureComparison` (`unchanged`, `changed`, `unknown`); an `unknown` verdict is refused with `api_change_refused` (`details.api_check = "unknown"`) unless the plan sets `allow_signature_change`, and an acknowledged one is recorded in `acknowledged_api_changes`. Previously a syntax repair could also remove or change a public method without acknowledgement. `SignatureGuard::changes()` keeps its old behaviour.
- Two runs that apply into the same receipt bundle are serialized from bundle claim to receipt write by a per-bundle lock. Previously a second run could claim the bundle while the first was still being authorized, apply the edit and record success, after which the first run failed on the changed source and overwrote that successful receipt with a failure. The second run now waits and is refused because the bundle already records an applied plan. Covered by a real two-process test.

## 0.6.2 - 2026-11-05

### Fixed

- Align method-insertion hardening tests with the current released agent-map planner: CRLF edit replacements are already normalized (never convert them a second time), and aliased-import safety may now be rejected by the planner before reaching agent-edit. Preserve consumer-side refusal assertions for older still-supported map versions.

### Tests

- Extend the PHP CI matrix to PHP 8.5 alongside 8.3 and 8.4.
- Prove compatibility against an installed released `voku/agent-map >=0.22.6` in the independent map+edit dogfood job, including a real method-copy plan with nullable native types and generic PHPDoc annotations. Apply and verify the resulting edit, while rejecting invalid generated imports.

### Compatibility

- Preserve the existing `voku/agent-map` Composer compatibility range and the current execution semantics; this patch release strengthens coverage of the latest supported map planner rather than reintroducing the obsolete method-copy implementation from #56.

## 0.6.1 - 2026-10-24

### Security

- Refuse `.git` and `.agent-edit` targets after realpath resolution in `FileTransaction`, including operations that would otherwise reach them through a resolved path.

## 0.6.0 - 2026-10-23

### Fixed

- A multi-line `find` / `find-file` written with `\n` never matched a CRLF file: the edit was refused with "same text with different whitespace", and a command line cannot carry a `\r` reliably, so CRLF files could only be edited a line at a time. When the exact text is not in a file whose line breaks are all `\r\n` and `find` has no `\r`, the CRLF spelling is now tried; it must match exactly, and uniqueness, `occurrence` and `all` apply to it. The replacement is written with the file's line ending, so no bare LF enters the file (the file is never normalized as a whole), and receipts, `verify` and `undo` record and restore the real bytes. A file that mixes LF and CRLF is not converted (exact text still matches); the refusal now says so. A text that already matches exactly is used as written.
- `add_use` put the first `use function` / `use const` of a file above its class imports (`use function Vendor\helper;` as the top block), against PSR-12 and PER-CS (class, function, const) and against the order of 175 of 183 files with mixed imports in a real-world corpus; a pinned test had recorded this by accident. A kind without imports yet now opens its block after the blocks of the kinds that precede it, separated by a blank line. `add_use` after an import that closes PHP on its own line (`use A\\One; ?>`), whether it appends to that kind's block or opens a later one, is refused with a pointer to `replace_text` instead of placing the import outside the PHP tags (it used to land after the `?>` and become output text). Existing imports are never reordered, and a class import added to a file that only has function imports still lands before them.
- `add_use` in a script that starts with a shebang line (`#!/usr/bin/env php` before `<?php`) put an import of a kind the file did not have yet (`function`, `const`, or the first import) at byte 0, outside the PHP tags: the script lost its shebang as first line, the `use` text became output, and repeating the call added it again. The import now goes after the open tag, also when markup precedes the first `<?php`. Found by adding imports to 800 real files.
- Re-indenting code that contains a heredoc or nowdoc whose closing marker is flush left (the usual way to write one in a test) shifted the code twice: the flush-left body counted as zero common indentation, so nothing was dedented, and the target indentation was added on top, and the heredoc content moved with it (`<?php` became `    <?php`). Replacing a method with its own text now leaves the file unchanged. A heredoc with a flush-left marker stays exactly as it is; one with an indented marker moves with its marker as before. Found by a round-trip check on 474 real methods (5 failed).
- `replace_body` and `insert_member` indented new code with a one-space unit in any space-indented file whose first indented line is a doc-comment continuation (` * text`), for example every file that opens with a file docblock or licence header: a replaced body landed at five spaces instead of eight, an inserted member's body at five instead of eight. The indentation unit is now taken from the first indented line of code; comment continuation lines and the content of multi-line strings and heredocs are skipped. Found by applying the symbol operations to 300 real files (28% of the operations were affected).
- `method_copy_plan` and `method_scaffold_plan` refused a `use` import written with CRLF ("must insert exactly one plain `use` statement"), although a destination file with CRLF line endings needs exactly that: the check, and the import-slot check, now accept `\r\n` as the line break (a stray or doubled break is still refused). Needed by an agent-map whose planners follow the destination's line ending instead of leaving a CRLF file with bare LF breaks.
- `agent-edit apply --allow-signature-change` (or any unknown option given without a value) reported "Missing value for option" instead of the unknown option. Unknown options are now named first, and for `--allow-signature-change` the message says to set `"allow_signature_change": true` in the plan.
- `add_use` did not see grouped imports (`use Foo\{Bar, Baz};`): it opened a separate import block with a blank line next to them, and it did not notice that `Foo\Bar` (or a function imported in a group) was already imported, or that an alias was taken. Grouped statements now count as imports of their kind for placement, duplicates and alias conflicts.
- Several `remove_symbol` edits of neighbouring declarations in one `source_edit_plan` failed with "Two edits overlap": each removal also takes the blank line it makes redundant, and for neighbours that is the same blank line. Removals that overlap or are separated by whitespace only are now applied one after the other and replaced by the one range that turns the file into that result, so a plan gives exactly the file that one plan per symbol gives (property-tested over every subset of the members of two class layouts, with no doubled blank line and none inside the braces). Removals around an untouched or separately edited member are unaffected.
- Symbol edits wrote the agent's own nesting into the file unchanged, so code indented with four spaces landed in a tab-indented file as `\t    return 1;` (tabs and spaces mixed on one line), and a heredoc in it could not be published at all (PHP refuses a marker indented with both). Re-indentation now writes the code's nesting levels in the target file's indentation (tabs, or its space width), also for the closing-marker prefix of a heredoc; alignment spaces beyond whole levels, comment continuation lines, string and heredoc content are kept. Nested heredocs keep their prefix as written.
- Symbol edits (`replace_symbol`, `replace_body`, `insert_member`) changed the value of a multi-line string literal: re-indentation added the target indentation to every continuation line of a single-quoted, double-quoted or backtick string (`'a\nb'` became `'a\n    b'`) and the common-indent removal stripped characters from them, with no error. Lines that start inside such a string are now left verbatim and do not count towards the common indentation; heredoc and nowdoc bodies still move together with their closing marker, which PHP removes again. Found by applying a `source_edit_plan` to a real test file.

### Changed

- `nikic/php-parser` is required at `^5.2` (was `^5.0`): the API guard parses PHP 8.4 property hooks and asymmetric visibility, which php-parser reads from 5.2.0; with 5.0 or 5.1 on an 8.4 host such a file would have yielded no verdict.
- The API guard (`api_change_refused`, `allow_signature_change`) now also covers non-private class constants, enum cases and non-private properties: removing or renaming one, narrowing it to private, or changing its visibility, setter visibility (PHP 8.4 `private(set)` and friends), `static`, `readonly`, `final` or declared type (for an enum case: its backing value, where whitespace inside a string literal counts and formatting or comments do not) needs `allow_signature_change` like a changed method signature. Before, deleting `public const MAX` or a public property was applied silently although other files read it. Values of constants and properties, private members, additions and promoted constructor parameters (already part of the constructor signature) are unchanged. This makes the guard stricter: an edit that removed such a member without acknowledgement used to apply and is now refused with the new reason.
- `apply --diff` and `edit --diff` without `--dry-run` are a `usage` error instead of being silently ignored. A real apply never printed a diff, so a caller that passed `--diff` believed it had one; the message says to add `--dry-run`.

## 0.5.0 - 2026-10-22

### Added

- `agent-edit instructions` emits coding-agent workflow guidance and capabilities from the executable registry, with an optional `--with-map` intersection so hosts can expose only plans supported by the installed `agent-map` version.
- `method_copy_plan@1.0` and `method_scaffold_plan@1.0` are executable through the existing transaction and exact-candidate verifier. Both require safe PHPStan-backed Map evidence; copies with owner dependencies still refuse before mutation.
- `source_edit_plan@1.0`, a caller-authored direct-edit capability that needs no `agent-map` index: exact `find`/`replace` anchors (unique, `occurrence` or `all`), optional per-edit file digests and `creates` for new files. Refusals are actionable (match line numbers, whitespace/line-ending differences, closest line). Rewritten and created PHP is syntax-checked and published through the new generic `FileTransaction` (stage, lint, back up, publish, roll back). A token-level `SignatureGuard` refuses removing, renaming or changing the signature of a class, function or non-private method unless `allow_signature_change` is set, and records the acknowledgement.
- `agent-edit edit FILE --find ... --replace ...` (one edit; `--find-file`/`--replace-file` for multi-line text), `agent-edit apply -` (plan on stdin), `agent-edit undo --bundle=PATH` and `agent-edit schema`. Direct-edit receipts bind per-file digests and pre-images; `undo` restores them only while every touched file still has the published digest. `verify` of a direct edit needs no Map.
- `agent-edit capabilities` reports `requires_map`; `--with-map` lists Map-free capabilities under `direct` instead of `executable_not_planned`.
- Symbol-addressed edits in `source_edit_plan`: `"op": "replace_symbol" | "replace_body" | "insert_member" | "remove_symbol" | "add_use"` name a declaration (`Class::method()`, `Class::$property`, `Class::CONSTANT`, `Enum::CASE`, `Class`, `function()`) instead of copying its text. Code is re-indented to its target and keeps the file's line ending; `replace_symbol` keeps an omitted doc comment or attribute list; `insert_member` places members at the start, end, `after` or `before` a member; `remove_symbol` leaves no doubled or dangling blank line; `add_use` inserts in sorted position and is a no-op for an existing import. Unknown or ambiguous symbols are refused with the declarations the file really has. Each symbol edit resolves against the file as read and is reduced to its smallest changed byte range, so the overlap check, API guard, syntax check, transaction, receipt and `undo` apply unchanged. The JSON schema lists every edit form as a `oneOf` variant.
- `EditEngine::undo()`, `EditEngine::preflight()`/`apply()` accept a `null` Map for Map-free plans, `ApplyRequest::$mapIndexPath` may be `null` for them, and `EditResult` carries applier `evidence`.

- `apply --dry-run` (and `edit --dry-run`) lists every file it would create, modify, move or delete with added/removed line counts; `--diff` prints the unified diff. The preview is derived only from the applier's own preflight result, and a test proves the previewed diff equals the diff of the real apply. `EditReceipt` gains `plannedChanges`, `diff` and `changedFiles`; a dry-run `execution.json` records `planned_changes` (never the diff).
- `--format=json` (or `--format json`) for `apply`, `edit` and `verify`: exactly one JSON document on stdout, also for a failure, with the same exit codes as text mode. Success carries `status`, `plan`, `bundle`, `changed_files` or `planned_changes` and a `next_action` (`verify` for a Map-free edit, `refresh_map_then_verify` for a Map plan); a failure carries `error.code`, `error.next_action`, `error.hint` and `error.details`. An `incomplete` verification names its `reason` (`residue_open`, `import_residue_open` or `scope_unproven`).
- Stable failure codes (`FailureCode`): `usage`, `input_not_found`, `plan_malformed`, `plan_unsupported`, `plan_refused`, `evidence_stale`, `evidence_changed`, `map_backend_unsupported`, `anchor_missing`, `anchor_ambiguous`, `edits_overlap`, `api_change_refused`, `target_exists`, `apply_failed` and `failed`. They are carried by `EditFailure` (a `RuntimeException`) and `InvalidInputFailure` (an `InvalidArgumentException`), so existing `catch` blocks and `getMessage()` callers keep working. A refused plan's `details` list every blocker, stale-evidence and blind-spot entry (up to 20). Failure sites that are not migrated stay unclassified (`failed`); nothing is guessed from message text.

- `method_copy_plan` / `method_scaffold_plan` hardening (tests in `MethodInsertionHardeningTest`, 40 cases, mutation-checked): a copy that needs a `use` import for a class the destination lacks is now executable (the planner publishes that import as a zero-length insertion, which the decoder used to reject, so such copies never ran); the declaration insertion must replace exactly the destination class's closing brace and, per the PHP tokenizer, declare exactly the named method and no other class member; every edit must target one file; the destination class, its closing line and the absence of a same-named method are re-proven against the Map; `verify` requires the rebuilt Map to declare the method on the destination class; owner dependencies are a classified `plan_refused` with the dependencies in `details`. A copy whose body uses a file-level `use X as Y` alias is refused, because agent-map imports the aliased class under its real name (voku/agent-map#158). The insertion text is parsed (nikic/php-parser) as the tail of the destination class: it must close exactly that class and add nothing after it. The declaration must replace the destination class's own closing-brace byte, not any `}` on the planned line, and a `use` import must sit exactly at the file's import slot (after the last import, else after the `namespace` line), as agent-map's planner places it.
- The shared edit applier and verifier understand a zero-length insertion (`expected` empty, start equal to end, text inserted before the byte at that offset). Only the insertion decoder accepts one; every other plan family still rejects an empty `expected`. An insertion at the very end of a file is legal, one past it is refused, and two insertions at one offset are refused as ambiguous.

- `class_scaffold_plan@1.0` is executable (decoder `ClassScaffoldPlanDocument`, applier on the shared `FileTransaction`, verifier `ClassScaffoldVerifier`): one new file whose content is proven, by parsing it (nikic/php-parser), to declare exactly the named type in the named namespace and nothing executable at the top level (a `declare` may not govern a statement or block); provenance, a Map that does not already declare the class and a free destination are re-proven; `verify` requires exactly the planned bytes at exactly that path. The Git-free scope observation now also records the absence of a path a plan creates.

### Changed

- An unsupported plan names the type and contract version it saw; an unparsable plan names the file and the parser message instead of a bare `Syntax error`.

### Fixed

- A `source_edit_plan` whose result is not valid PHP is refused while the plan is prepared, with the parser message and the offending line, so `--dry-run` no longer reports `prepared` for it (previously only the publishing `php -l` caught it).
- Rename and move verification matched a rewritten token as a substring: renaming `greet` to `name` was "verified" by the `name` inside `$name` after the call site was reverted, although the code then called an undefined method. Identifier-shaped replacements now only count as whole identifiers, and a bare name never as part of a `$variable`.
- Re-running `apply` into a bundle that records an applied plan overwrote its receipt with `runner_failed` while the old `passed` verification result stayed. Such a bundle is now never overwritten (also not by a dry run); any other bundle drops a stale verification result before a new receipt is written. `undo` likewise removes the verification result of the state it restored.
- Verifying an edit of a file Git ignores no longer fails with "changed_files do not match plan scope": ignored plan files are recorded at apply time, proven by digest and reported in `git_ignored_files_proven_by_digest_only`.
- `apply --map-root` outside the project root was accepted, producing a bundle `verify` can never check; it is now refused before any write. An absolute `--output-dir` named through a symlinked directory (a shell's `$PWD`, macOS `/tmp`) is resolved before the inside-root check instead of being refused.
- A missing plan file reported `Refactor refactor plan not found`; it now reads `Plan file not found` (and `Map index not found`, `Map root not found`).
- The top-level help listed `verify` without `--accept-residue`, and `verify --help` omitted class removal plans and the `use` import residue check.
- Residue verification trusted the scanner's capped reference list: with more than 200 historical mentions (a long `CHANGELOG.md` sorts first) it reported `open: 0` yet kept an otherwise passed result `incomplete`, and real mentions later in path order were never counted. The scan is now uncapped, `open`/`historical` are exact, and only the listed open references are capped at 50 (`truncated` says so).
- `FileTransaction` published a rewritten file by moving the original to its backup and then moving the staged file in, so for a moment the file did not exist. A parallel `agent-edit edit` whose unlocked preflight read it then failed with "does not exist as a regular file" (seen in CI). The original is now kept in place (hard-link backup, copy where links are unsupported) and replaced by one atomic rename; rollback renames the backup back over a rewritten or deleted path. Staged files and copied backups are created with their final mode before any byte is written, so a `0600` file's content is never briefly readable under the umask default, and a backup is registered before it is created so rollback removes a partial one.

## 0.4.4 - 2026-10-09

### Added

- `verify` reports `use` imports orphaned by a `method_removal_plan`, `method_move_plan`, `property_removal_plan` or `class_constant_removal_plan` deletion: an import whose alias occurred in the deleted text and no longer occurs in the edited file is listed in an `import_residue` block (`clear`, `open` or `accepted`). While open, an otherwise `passed` result is `incomplete` (CLI exit code 3); `--accept-residue=REASON` records a disposition. `apply` still performs only the plan's exact edits.

## 0.4.3 - 2026-10-09

### Changed

- The `verify` residue scan now also covers `class_removal_plan`: Markdown and template mentions of the removed class keep an otherwise `passed` verification `incomplete` until fixed or accepted with `--accept-residue`.

## 0.4.2 - 2026-10-08

### Changed

- Accept `voku/agent-map` `^0.20.0 || ^0.21.0 || ^0.22.0`, so installs can resolve agent-map 0.22.0 (adds `MapPreparationService::rebuild()` and output materialization; no plan contract changes). The suite and PHPStan pass against agent-map 0.22.0.

## 0.4.1 - 2026-10-08

### Changed

- Accept `voku/agent-map` `^0.20.0 || ^0.21.0`, so installs can resolve agent-map 0.21.0 (adds `agent-map watch`; no plan contract changes). The suite and PHPStan pass against agent-map 0.21.0.

## 0.4.0 - 2026-10-06

### Added

- `class_removal_plan@1.0` is executable: `apply` deletes the single file owned by the target class after re-proving plan provenance, the file hash, sole declaration and absence of incoming Map evidence (restored on failure), and `verify` requires the file and class to be absent from a rebuilt Map with `changed_files` exactly the deleted path. `review_required`, `blocked`, stale, edit-carrying, move-carrying or multi-deletion plans are refused before any change.

## 0.3.0 - 2026-10-06

### Added

- `verify` re-scans Markdown and Twig / Smarty / Blade files for the old symbol after a `method_rename_plan`, `class_rename_plan` or `method_removal_plan` and records a `residue` block (`clear`, `open` or `accepted`, with counts and the first non-historical references) in `verification-result.json`. While non-historical mentions remain, an otherwise `passed` result is `incomplete` (CLI exit code 3); changelog-style files count as historical and never block. `--accept-residue=REASON` (`verify(..., acceptResidue:)`) records a disposition and keeps the verdict `passed`. Requires `voku/agent-map` `^0.20.0`.

### Fixed

- Git command path output now accepts CRLF line endings without treating the carriage return as part of the repository or project path.

## 0.2.2 - 2026-10-05

### Changed

- A refused plan now explains itself with the owner's own evidence: the refusal sentence is followed by the plan status and the first Map blockers, stale-evidence entries or blind spots (bounded, with a `(+N more)` count), for all six plan families. A removal blocked by a live call site now names that call site instead of only saying "not safe".
- `agent-edit apply` reports an unknown option together with the accepted ones (`--task`, `--map-index`, `--map-root`, `--output-dir`, `--dry-run`) and no longer calls its own options "refactor" options.

### Fixed

- Git-free file-move receipts now observe both the removed source and the new destination by recording validated destination absence before publication.
- A failed verification attempt now removes the previous verification result so consumers cannot read an outdated `passed` verdict.
- Git working-tree observations preserve whitespace in repository and project directory names, including changes to already dirty files.
- A refusal that produces no receipt (dry-run preflight refusal of a `blocked` plan, unsupported plan type/contract version, host authorization refusal) no longer leaves an empty receipt bundle directory behind. Found by replaying a real fail-closed `method-removal-plan` against `agent-recall-compiler`: hosts that count every bundle directory of a task would read the empty one as a missing verification result.

## 0.2.1 - 2026-10-04

### Fixed

- A receipt write failure after a successful publication now raises `ReceiptNotPersistedException` (naming the changed files and stating that no receipt exists) instead of an anonymous "Unable to publish refactor evidence" error, and a failure-receipt write error no longer masks the original apply failure. Receipt writes no longer emit PHP warnings on `rename`/`file_put_contents` failure.

### Added

- A real two-process `MutationLock` proof covers serialization for the same project (including symlinked root spellings), independence across different projects, and lock recovery after a killed holder process.

## 0.2.0 - 2026-10-04

### Added

- Git-free verification evidence: when Git is unavailable, `applyWithReceipt` stores a bound `map-scope-before.json` (Map-indexed path → sha256) and records `changed_files_source: map_manifest_diff`; `verify` diffs it and returns `status: incomplete` / `scope.status: scope_unproven` (CLI exit 3), never `passed`. Receipts and results produced with Git are unchanged. New public contract: `changed_files_source: map_manifest_diff`, `scope_evidence`, `status: incomplete`, `scope.status: scope_unproven` and CLI exit code `3`.

### Changed

- The snapshotter observation contracts (subdirectory Git root, no repository, untracked/deleted files, linked worktree) are now covered by agent-edit's own test suite.

## 0.1.1 - 2026-10-04

### Fixed

- A failed authorized mutation attempt now persists a `runner_failed` receipt after the rollback has been observed (while the mutation lock is still held), then rethrows the original exception. Authorization refusals and failures before the pre-mutation snapshot remain receipt-free.

### Added

- Standalone real-filesystem publication-rollback dogfood in CI, and README documentation of the failed-mutation receipt contract.

## 0.1.0 - 2026-10-04

### Added

- Initial extraction of the deterministic refactor mutation subsystem from `agent-loop` (`src/Edit/Refactor`): plan documents and provenance evidence, the shared transactional applier, the six rename contracts plus class/method move and method/property/class-constant removal, and their verifiers.
- `EditEngine` package API (`preflight`, `apply`, `applyWithReceipt`, `verify`), `agent-edit apply|verify|capabilities` CLI and the executable capability registry (`capabilities --with-map` intersects with `agent-map plan-capabilities`).
- Removed loop coupling: no `ProjectLayout`, no `ExecutionContractStore`; host authorization is an injected `authorizeMutation` hook. The CLI is a thin adapter over `EditEngine`.
