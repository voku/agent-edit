# Package API

`voku\AgentEdit\EditEngine` is the only authority; `agent-edit apply|verify|capabilities` are argument/print adapters over it.

```php
$engine = new voku\AgentEdit\EditEngine();

$engine->preflight($plan, $map, $root);          // validate everything, write nothing
$engine->apply($plan, $map, $root);              // mutation lock + transactional apply (no receipt)

$receipt = $engine->applyWithReceipt(new voku\AgentEdit\Receipt\ApplyRequest(
    repositoryRoot: $root, planPath: $planFile, mapIndexPath: $mapFile, mapRoot: $root,
    outputDirectory: $bundleDir, label: 'my-task', dryRun: false,
    authorizeMutation: static fn (string $label) => $host->assertMayMutate($label), // must throw to refuse
));

$read = voku\AgentEdit\Receipt\EditReceipt::fromBundle($bundleDir); // typed receipt; fails closed on schema drift
$read->repositoryPaths();                                   // repository-relative files it changed or would change

$result = $engine->verify($root, $bundleDir, $mapFile); // after rebuilding the Map; writes verification-result.json
$undo = $engine->undo($root, $bundleDir, $hostAuthorize); // optional host hook guards the restore too
$recovery = $engine->recover($root, $bundleDir, $hostAuthorize); // resolve a pending publication-journal.json
```

Plan type and contract version are routed only through `CapabilityRegistry`. Anything it does not list (an unknown type, or a known type with an unknown `contract_version`) is rejected before any source is read.
