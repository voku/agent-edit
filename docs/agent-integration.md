# Using agent-edit from a coding agent

## Make the tools visible to the host

Installing the packages is not enough for a coding agent to use them. In the [route experiment](route-experiment.md), 14 of 16 agents that had the tools but no mention of them edited natively. A headless Claude Code run on 2026-12-12 with the tools as ordinary Composer dev dependencies did the same: it read `composer.json`, then wrote its own script. With the section below in its instruction file, the same host on the same task planned with agent-map, applied with agent-edit and ran `verify`.

Put the generated guidance where your host reads project instructions (`AGENTS.md`, or `CLAUDE.md` importing it):

```bash
{
  printf '\n## Refactoring tools\n\n`vendor/bin/agent-map` and `vendor/bin/agent-edit` are installed. Use them when they fit the change.\n\n'
  vendor/bin/agent-map plan-capabilities --format=json | vendor/bin/agent-edit instructions --with-map=- --format=text
} >> AGENTS.md
```

That is about 3 KB of context. Regenerate it after updating either package, because the listed plans are the installed Map/Edit intersection. It makes the tools known, not mandatory: in both runs above the result was equally correct, and the tool route cost more calls and time on a rename the agent could script. Expect a benefit where the plan's evidence matters (semantic callers, refusals on stale or ambiguous source), not on every edit.

## Output for agents

`--format=json` makes every `apply`, `edit` and `verify` call one parseable document on stdout (a failure included; nothing is split onto stderr) with the same exit codes as text mode. A dry run shows what would change before anything is written:

```bash
vendor/bin/agent-edit apply plan.json --dry-run --diff --format=json   # planned_changes + unified diff, no source written
vendor/bin/agent-edit edit src/Calc.php --find='a - b' --replace='a + b' --dry-run --diff
vendor/bin/agent-edit apply plan.json --task T1 --format=json          # changed_files + next_action
```

A failure looks like this, and `error.code` is stable:

```json
{"schema_version": "1.0", "command": "apply", "ok": false,
 "error": {"code": "anchor_ambiguous", "message": "edits[0]: `find` occurs 2 times in src/Calc.php ...",
           "next_action": "disambiguate_anchor", "hint": "Nothing was changed. `find` matches more than once; ...",
           "details": {"path": "src/Calc.php", "edit": 0, "matches": 2}}}
```

| `error.code` | meaning | `next_action` |
| --- | --- | --- |
| `usage`, `input_not_found` | bad command line, missing file | `fix_arguments`, `provide_input` |
| `plan_malformed`, `plan_unsupported`, `plan_refused` | the plan breaks its contract, is not executable, or is blocked/unsafe | `replan` |
| `evidence_stale`, `evidence_changed` | the Map or the source moved since the plan was made | `refresh_map_and_replan` |
| `map_backend_unsupported` | the plan needs a PHPStan-backed Map | `rebuild_map_with_phpstan` |
| `anchor_missing`, `anchor_ambiguous`, `edits_overlap` | a direct edit's text is absent, matches twice, or two edits touch the same text | `reread_and_retry`, `disambiguate_anchor`, `merge_edits` |
| `source_hash_required` | the host requires `expected_source_sha256` and a direct edit has none | `add_source_hash` |
| `api_change_refused` | a direct edit would change a public declaration | `use_map_plan_or_acknowledge` |
| `target_exists` | a file to create already exists | `edit_existing_file` |
| `apply_failed`, `failed` | rolled back / not classified | `inspect_working_tree`, `report` |
| `recovery_required` | sources were published but the receipt is missing, or the bundle has a pending publication journal | `recover_bundle` |

`next_action` names the only recovery that is legal for that cause; it carries no authority, a caller still decides. A cause that is not classified is reported as `failed`/`report`, never guessed from the message. A dry run still writes a `prepared` receipt bundle (so a host can see the attempt); it never writes source, and its diff is printed, not persisted.

What an agent should see and which plans it may use: [Capabilities](capabilities.md).
