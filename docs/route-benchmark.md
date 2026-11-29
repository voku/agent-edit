# Route benchmark: method and findings

The measured table lives in the [README](../README.md#route-benchmark), between generated markers that `php tools/route-benchmark.php --check` compares with the snapshot. This page explains how it is measured and what it does and does not show.

[`php tools/route-benchmark.php`](../tools/route-benchmark.php) runs the same tasks through each route a coding agent can take and measures the mechanical part of each route; CI runs it with `--check`. Every route starts from the same task statement, which names the target symbol:

- **map+edit:** an agent-map plan applied by agent-edit, run for real.
- **direct:** a `source_edit_plan` applied by agent-edit, run for real.
- **native-ideal:** a simulated exact-replace editor that makes no mistakes. It edits whole lines: one old/new pair per changed hunk of a line diff, grown by whole lines of context until the old text is unique, applied for real, so the result is checked, not assumed. Its counts are a line-based baseline, not a proven minimum: a smaller unique substring can sometimes do the same change.
- **native-naive:** a plausible shortcut: replace `->total()` in every file that contains it.

Each result is compared with a hand-written expected tree and executed. The fixture has traps: an unrelated `Cart::total()` called on the same line as `Invoice::total()`, a SQL string, an array key and a comment that all contain `total`.

How the columns are counted:

- **Discovery calls:** what a route needs beyond the task statement to find the places to change. For a native editor that is a grep; for Map + Edit it is building the map.
- **Bytes read:** grep output, the files inspected, and the output of every agent-edit and agent-map command run.
- **Bytes authored:** old and new text, the plan JSON, or the planner command line.
- **Tool calls:** shown twice:
  - per edit, one call per exact replacement;
  - batched, with one multi-edit call per file, which hosts that support batching can use.

`--check` compares every row with [`tools/route-benchmark.expected.json`](../tools/route-benchmark.expected.json), and the README table with the measured rows. A change in any number fails CI until it is reviewed and recorded with `--write`.

What it shows:

- **Cross-file rename: Map + Edit.** 79 % fewer authored bytes and 57 % fewer read bytes than the line-based native-ideal editor, and 3 tool calls instead of 8, even when the native editor batches its edits per file. The plausible native shortcut rewrote the unrelated `Cart::total()` calls and broke the code. The benchmark also found that the Map route used to refuse this task, because two `total()` calls share a line; agent-map 0.24.0 keeps such calls apart by their byte range.
- **Local body change: native editing.** It is cheaper: the direct plan carries JSON overhead and its result output. Use a direct plan here for its guarantees (receipt, `undo`, API guard, read-time digest), not for cost.
- **Removal: Map + Edit, then native.** The Map plan authors the fewest bytes (110) and also proves that nothing calls the method. A native editor needs the whole method as its `old` text (172 bytes), and still beats a direct `remove_symbol` plan (217 bytes), whose JSON envelope costs more than the method it removes. Direct removal is worth it for the API guard, receipt and `undo`, not for cost.
- **Native-ideal is checked, not assumed.** Its edits are applied the way an exact-replace tool applies them. Making that real exposed a bug in the benchmark's own edit generator: an earlier version reported 507 authored bytes for this removal, because its edits only appeared correct.

What it does **not** show is agent effectiveness. It measures no model behaviour: not the tokens an agent spends deciding, not its mistakes and retries, not instruction overhead, and not whether an agent picks the right route unprompted. The native-ideal editor never errs. These numbers are lower bounds for the mechanical part of each route, not productivity. A real-agent comparison is in [`docs/route-experiment.md`](route-experiment.md). Run 1 (12 in-session runs) hit a ceiling: every arm was correct on every case. Unprompted, agents never used the tools. With guidance, the only use was a direct edit where native editing is cheaper, and no agent used agent-map. Run 2 used harder cases: an interface rename with unrelated same-name methods on the same lines, and a 25-file real-code rename. All 12 runs were again correct, and none used either tool, not even with guidance. Run 3, a rename of 241 sites in 110 generated files, was also correct in every arm: the agents applied the edits in bulk, mostly with throwaway resolver scripts they wrote themselves, instead of using Map + Edit. In Run 4, with the tools inside the workspace, every agent on that rename used Map + Edit, unprompted ones included, and was equally correct but slower. Its stale-read result was withdrawn, because the concurrent writer could fire before the agent read the file; Run 7 repeated it with a corrected writer, and all six agents handled the concurrent edit. Run 6 gave the first correctness difference: on a rename whose correct shape is project policy, agents with the project's `MEMORY.md` and ItpContext rules were right 4/4, agents without them 0/4, with or without the editing tools. Run 8 closed the loop: when the workflow required agents to record what they learned in `MEMORY.md` and as `#[Rule]`, the next agent kept the policy 3/3, against 0/3 without that step. So far that is evidence for keeping project knowledge where agents read it, and no evidence for adding routing between edit routes. Preparing Run 2 did find that interface-method plans could not be applied before agent-edit 0.8.1.
