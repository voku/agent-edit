# Capabilities

```bash
vendor/bin/agent-edit capabilities --format=json
vendor/bin/agent-map plan-capabilities --format=json | vendor/bin/agent-edit capabilities --with-map=-
vendor/bin/agent-edit instructions --format=json
vendor/bin/agent-map plan-capabilities --format=json | vendor/bin/agent-edit instructions --with-map=- --format=text
```

The second command intersects what Map can *plan* with what agent-edit can *execute*: `executable`, `planned_not_executable` (a contract Map publishes that agent-edit cannot yet execute) and `executable_not_planned`. A host should expose only the intersection to a coding agent.

`instructions` emits a short operating procedure and the plan commands from the same executable capability registry. Without `--with-map`, it labels the registry as an upper bound; piping current Map capabilities through `--with-map=-` resolves the exact installed intersection. Hosts can include this output in a coding agent's context instead of maintaining a second, drifting list of executable refactors.

Put `--format=text` into a coding agent's context. The JSON and TOON forms add machine-readable capability data for hosts (each plan twice: the agent-facing description and the registry record), which an agent does not need. Measured with all 16 plans:

| Form | Bytes | Approx. tokens (bytes / 4) |
| --- | ---: | ---: |
| `--format=text` | 2,946 | ~740 |
| `--format=toon` | 10,331 | ~2,580 |
| `--format=json` | 16,121 | ~4,030 |

The six rules themselves are about 1,620 bytes in every form. `CapabilitiesTest` keeps the text form under 3,200 bytes and checks that it carries every rule and plan command of the JSON form. This measures cost only, not whether the rules change what an agent does.

The guidance keeps the boundary explicit: Map proposes a versioned plan, agent-edit validates and applies only that plan, and the host handles arbitrary behavioral edits and their semantic review. It does not add model calls or make agent-edit a free-form editor.

`class_removal_plan` deletes exactly one whole file: the plan must be `safe` (no blockers, blind spots or stale evidence), publish no edits or moves, and name the single owned source file with its hash. Apply re-proves the hash, the target's sole declaration and the absence of incoming Map evidence before the file is moved aside, hash-checked and discarded; verify requires the file and class to be gone from a rebuilt Map.

Executable contracts (all `@1.0`): `method|function|class|property|class_constant|parameter_rename_plan`, `class_move_plan`, `method_move_plan`, `method_copy_plan`, `method_scaffold_plan`, `method_removal_plan`, `property_removal_plan`, `class_constant_removal_plan`, `class_scaffold_plan`, `class_removal_plan`, and the caller-authored, Map-free `source_edit_plan` (see [Direct edits](direct-edits.md#direct-edits-quick-fixes-without-a-map)).

`function_rename_plan` can also name a function of another language (`other_languages`), such as `function:app/cart.blood#total` of Blood or `function:src/cart.ts#total` of TypeScript. agent-map publishes such plans from 0.26.38 on; older versions refuse. The plan holds the places that the tool of that language found, so `requires_phpstan` does not count for it, and the files are not given to PHP's syntax check. Nothing checks them after the edit: run the compiler of that language. Such a plan cannot edit a PHP file.

`class_scaffold_plan` creates exactly one new file through the same all-or-nothing `FileTransaction` as direct edits: the plan must be `safe`, publish one `file_creation` edit and no moves, and the file must be a PHP open tag, optional `declare`, an optional `namespace`, `use` imports and exactly one class, interface, trait or enum named as planned (nothing executable at the top level, checked with the PHP tokenizer). Apply re-proves provenance, that the Map does not already declare the class and that the destination path is free (not even a dangling link) with no symlinked parent leaving the project root; the content is staged and `php -l` checked, and a failure removes the file and the directories it created. `verify` requires the file to hold exactly the planned bytes, the observed changed files to be exactly that path and the rebuilt Map to index it. For a new file whose content you author yourself, a `source_edit_plan` `creates` entry is the lighter route; the scaffold plan is for a Map-proven, PSR-4-placed declaration.

`method_copy_plan` and `method_scaffold_plan` are executable only when Map publishes a `safe` plan with empty blind-spot, stale and blocker evidence. A copy that refers to `$this`, `self` or `static` across class ownership is `review_required`, so agent-edit refuses it rather than copying behavior it cannot prove. Both contracts preserve Map's exact insertions and need a PHPStan-backed Map; they do not permit a host to invent a method body or patch the plan by hand.
