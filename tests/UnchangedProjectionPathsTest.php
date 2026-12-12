<?php

declare(strict_types=1);

namespace voku\AgentEdit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentEdit\Cli\CliApplication;
use voku\AgentEdit\EditEngine;
use voku\AgentEdit\Failure\InvalidInputFailure;
use voku\AgentEdit\Receipt\ApplyRequest;
use voku\AgentEdit\Tests\Support\CachedAgentMapBuilder;
use voku\AgentEdit\Verify\ChangedFileScope;
use voku\AgentMap\Index\IndexWriter;

/**
 * `unchangedProjections` is public API for any embedding host (voku/agent-edit#94): the paths are validated for every
 * plan type, spelled canonically before they are matched, and recorded repository-relative under a nested map root.
 */
final class UnchangedProjectionPathsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-edit-projection-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPaths(): iterable
    {
        yield 'absolute' => ['/etc'];
        yield 'windows drive' => ['C:\\generated'];
        yield 'parent escape' => ['../outside'];
        yield 'inner parent segment' => ['generated/../README.md'];
        yield 'empty' => [''];
        yield 'the repository itself' => ['./'];
    }

    #[DataProvider('invalidPaths')]
    public function testADirectEditBundleRefusesAnInvalidProjectionPathLikeAMapPlanBundle(string $path): void
    {
        mkdir($this->root . '/src', 0o775, true);
        file_put_contents($this->root . '/src/Calc.php', "<?php\n\nfunction add(int \$a, int \$b): int\n{\n    return \$a - \$b;\n}\n");
        exec('cd ' . escapeshellarg($this->root) . ' && git init -q . && printf ".agent-edit/\\n" > .gitignore && git add -A && git -c user.email=t@example.invalid -c user.name=t commit -qm init', $out, $git);
        self::assertSame(0, $git, implode("\n", $out));
        ob_start();
        $exit = (new CliApplication($this->root))->run(['agent-edit', 'edit', 'src/Calc.php', '--find', '$a - $b', '--replace', '$a + $b', '--task', 'direct']);
        $output = (string) ob_get_clean();
        self::assertSame(0, $exit, $output);
        $engine = new EditEngine();
        self::assertSame('passed', $engine->verify($this->root, '.agent-edit/receipts/direct')['status']);

        try {
            $engine->verify($this->root, '.agent-edit/receipts/direct', unchangedProjections: [$path]);
            self::fail('a direct edit bundle accepted the projection path: ' . $path);
        } catch (InvalidInputFailure $failure) {
            self::assertStringContainsString('repository-relative', $failure->getMessage());
        }
    }

    public function testAnInvalidProjectionPathStillInvalidatesAnEarlierPassedVerdict(): void
    {
        $engine = $this->applyRename($this->root);
        $verdict = $this->root . '/.agent-edit/receipts/rename/' . EditEngine::VERIFICATION_FILE;
        self::assertSame('passed', $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/map.json', '.', null, ['generated/skill'])['status']);
        self::assertFileExists($verdict);

        try {
            $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/map.json', '.', null, ['/etc']);
            self::fail('an absolute projection path was accepted');
        } catch (InvalidInputFailure) {
        }

        self::assertFileDoesNotExist($verdict, 'a refused verify must not leave the earlier passed verdict behind');
    }

    public function testANestedBundleIsVerifiedOnlyUnderTheMapRootItWasAppliedUnder(): void
    {
        $engine = $this->applyRename($this->root . '/sub');
        mkdir($this->root . '/other', 0o775, true);

        try {
            $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/sub/map.json', 'other', null, ['sub/generated/skill']);
            self::fail('a bundle applied under sub was verified against other');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('does not match the map root the bundle was applied under: sub', $failure->getMessage());
        }
        try {
            $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/sub/map.json', '.', null, ['sub/generated/skill']);
            self::fail('a bundle applied under sub was verified against the repository root');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('Verification map root . does not match', $failure->getMessage());
        }

        self::assertSame('passed', $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/sub/map.json', 'sub/', null, ['sub/generated/skill'])['status']);
    }

    public function testRepeatedSeparatorsAndDotSegmentsNameTheSameProjection(): void
    {
        $engine = $this->applyRename($this->root);

        $result = $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/map.json', '.', null, ['./generated//skill/', 'generated\\skill']);

        self::assertSame('passed', $result['status']);
        self::assertSame(['clear', 1], [$result['residue']['status'], $result['residue']['excluded']]);
        self::assertSame(['generated/skill'], $result['residue']['unchanged_projections']);
    }

    public function testANestedMapRootMatchesMapRelativeButRecordsRepositoryRelativePaths(): void
    {
        $engine = $this->applyRename($this->root . '/sub');

        $result = $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/sub/map.json', 'sub', null, ['sub//generated/skill', 'docs/elsewhere']);

        self::assertSame('passed', $result['status']);
        self::assertSame(['clear', 1], [$result['residue']['status'], $result['residue']['excluded']]);
        self::assertSame(['sub/generated/skill'], $result['residue']['unchanged_projections'], 'the evidence is repository-relative; a path outside the map root excluded nothing and is not recorded');
        $persisted = json_decode((string) file_get_contents($this->root . '/.agent-edit/receipts/rename/' . EditEngine::VERIFICATION_FILE), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['sub/generated/skill'], $persisted['residue']['unchanged_projections']);
    }

    public function testANestedMapRootPlanVerifiesInGitAndAChangeOutsideTheMapRootFailsClosed(): void
    {
        // Git reports `sub/src/Service.php`, the plan names `src/Service.php`: the receipt records the map root so
        // both are compared in the plan's frame.
        $this->applyRename($this->root . '/sub');
        $receipt = json_decode((string) file_get_contents($this->root . '/.agent-edit/receipts/rename/' . EditEngine::RECEIPT_FILE), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('sub', $receipt['map_root']);
        self::assertSame(['sub/src/Service.php'], $receipt['changed_files']);
        self::assertSame('git_status_diff', $receipt['changed_files_source']);
        self::assertSame('src/Service.php', ChangedFileScope::mapRelative($receipt, 'sub/src/Service.php'));
        self::assertSame('src/Service.php', ChangedFileScope::mapRelative([], 'src/Service.php'), 'a receipt without a nested map root is read as before');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('outside the map root sub');
        ChangedFileScope::mapRelative($receipt, 'subdir/src/Service.php');
    }

    public function testOnlyTheNamedProjectionIsExcluded(): void
    {
        $engine = $this->applyRename($this->root . '/sub');

        // A map-root-relative spelling, a sibling sharing the name prefix and the other tree exclude nothing.
        foreach ([['generated/skill'], ['sub/generated/ski'], ['sub/generated/skill-notes'], ['sub/docs']] as $unrelated) {
            $result = $engine->verify($this->root, '.agent-edit/receipts/rename', $this->root . '/sub/map.json', 'sub', null, $unrelated);

            self::assertSame('incomplete', $result['status'], implode(',', $unrelated));
            self::assertSame(['generated/skill/flow.md'], array_column($result['residue']['references'], 'path'));
        }
    }

    /** A PHP method rename whose only residue is one generated copy below `$project`/generated/skill. */
    private function applyRename(string $project): EditEngine
    {
        mkdir($project . '/src', 0o775, true);
        mkdir($project . '/generated/skill', 0o775, true);
        file_put_contents($project . '/src/Service.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Demo;\n\nfinal class Service\n{\n    public function oldName(): void\n    {\n    }\n}\n");
        file_put_contents($project . '/generated/skill/flow.md', "Call `Service::oldName()` to start.\n");

        $map = CachedAgentMapBuilder::build($project, ['src'], []);
        $file = $map->file('src/Service.php');
        self::assertNotNull($file);
        $start = strpos((string) file_get_contents($project . '/src/Service.php'), 'oldName');
        self::assertIsInt($start);
        $target = 'method:Demo\\Service::oldName';
        file_put_contents($project . '/plan.json', json_encode([
            'type' => 'method_rename_plan',
            'contract_version' => '1.0',
            'status' => 'safe',
            'target_id' => $target,
            'original_name' => 'oldName',
            'replacement_name' => 'newName',
            'family' => [$target],
            'provenance' => ['map_digest' => $map->mapDigest(), 'backend' => $map->backend, 'analysis_fingerprint' => $map->fingerprint?->toArray()],
            'edits' => [[
                'path' => 'src/Service.php', 'source_sha256' => $file->sha256,
                'start_file_pos' => $start, 'end_file_pos' => $start + 6, 'line_start' => 9, 'line_end' => 9,
                'expected' => 'oldName', 'replacement' => 'newName', 'role' => 'declaration', 'symbol_id' => $target, 'resolution' => 'parser_resolved',
            ]],
            'blind_spots' => [], 'stale_evidence' => [], 'blockers' => [], 'not_observable' => [],
        ], JSON_THROW_ON_ERROR));
        (new IndexWriter())->write($map, $project . '/map.json');
        exec('cd ' . escapeshellarg($this->root) . ' && git init -q . && printf "map.json\\nplan.json\\n.agent-edit/\\n" > .gitignore && git add -A && git -c user.email=t@example.invalid -c user.name=t commit -qm init', $out, $exit);
        self::assertSame(0, $exit, implode("\n", $out));

        $engine = new EditEngine();
        $engine->applyWithReceipt(new ApplyRequest(
            repositoryRoot: $this->root,
            planPath: $project . '/plan.json',
            mapIndexPath: $project . '/map.json',
            mapRoot: $project,
            outputDirectory: $this->root . '/.agent-edit/receipts/rename',
            label: 'rename',
        ));
        (new IndexWriter())->write(CachedAgentMapBuilder::build($project, ['src'], []), $project . '/map.json');

        return $engine;
    }
}
