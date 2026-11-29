# Map plan workflow

A change that reaches other files goes through a versioned `agent-map` plan. agent-edit revalidates it against the current source and Map, applies it transactionally and verifies it against a refreshed Map.

```bash
vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json
vendor/bin/agent-map method-move-plan 'App\Foo::helper' 'App\Bar' --format=json > plan.json

vendor/bin/agent-edit apply plan.json --dry-run --task move-helper   # validate everything; change no source, write a prepared receipt bundle
vendor/bin/agent-edit apply plan.json --task move-helper             # transactional apply + receipt bundle

vendor/bin/agent-map build --root=. --paths=src --out=.agent-map/php-symbols.json   # refresh the map
vendor/bin/agent-edit verify --bundle=.agent-edit/receipts/move-helper
```

`apply` writes `execution.json` (the receipt) into `--output-dir` (default `.agent-edit/receipts/<label>`; `--task LABEL` sets the label, default `plan-<sha256 prefix>`). `verify` re-reads that receipt, the bound plan and the refreshed Map and writes `verification-result.json`. Each verification attempt first removes the previous result, so a failed attempt cannot leave an earlier `passed` verdict in the bundle.

Which plans agent-edit can execute, and the extra rules for removal, scaffold, copy and scaffold-method plans: [Capabilities](capabilities.md). What `execution.json` binds and how `verify` decides: [Receipts, residue and recovery](receipts.md).
