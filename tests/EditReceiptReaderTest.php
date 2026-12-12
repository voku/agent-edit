<?php

declare(strict_types=1);

namespace voku\AgentEdit\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use voku\AgentEdit\EditEngine;
use voku\AgentEdit\Failure\EditFailure;
use voku\AgentEdit\Failure\FailureCode;
use voku\AgentEdit\Receipt\ApplyRequest;
use voku\AgentEdit\Receipt\EditReceipt;
use voku\AgentEdit\Receipt\PublicationJournal;
use voku\AgentEdit\Tests\Support\CachedAgentMapBuilder;
use voku\AgentEdit\Verify\MapManifestEvidence;
use voku\AgentMap\Index\IndexWriter;

/**
 * Hosts read a persisted receipt through {@see EditReceipt::fromBundle()} and ask it which repository files it
 * touched, instead of decoding `execution.json` and guessing the frame of each path.
 */
final class EditReceiptReaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-edit-receipt-reader-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0o775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testAnApplyUnderANestedMapRootNamesRepositoryRelativePaths(): void
    {
        $returned = $this->applyRename($this->root . '/sub', false);
        $read = EditReceipt::fromBundle($this->root . '/.agent-edit/receipts/rename');

        foreach ([$returned, $read] as $receipt) {
            self::assertSame('sub', $receipt->mapRoot);
            self::assertSame('git_status_diff', $receipt->changedFilesSource);
            self::assertSame(['sub/src/Service.php'], $receipt->repositoryPaths());
        }
        self::assertSame(['runner_succeeded', 'method_rename_plan', 'method:Demo\\Service::oldName'], [$read->status, $read->planType, $read->targetId]);
    }

    public function testADryRunUnderANestedMapRootPrefixesItsMapRelativePlannedPaths(): void
    {
        $returned = $this->applyRename($this->root . '/sub', true);
        $read = EditReceipt::fromBundle($this->root . '/.agent-edit/receipts/rename');

        self::assertSame('src/Service.php', $read->plannedChanges[0]['path'], 'the receipt keeps the plan frame');
        self::assertSame(['sub/src/Service.php'], $read->repositoryPaths());
        self::assertSame(['sub/src/Service.php'], $returned->repositoryPaths());
    }

    public function testMapManifestEvidenceIsMapRelativeAndGetsTheMapRootPrefix(): void
    {
        $this->writeReceipt(['map_root' => 'sub', 'changed_files' => ['src/A.php'], 'changed_files_source' => MapManifestEvidence::SOURCE]);

        self::assertSame(['sub/src/A.php'], EditReceipt::fromBundle($this->root)->repositoryPaths());
    }

    public function testAMoveNamesBothItsSourceAndItsFinalPath(): void
    {
        $this->writeReceipt(['changed_files' => [], 'planned_changes' => [['path' => 'src/A.php', 'change' => 'move', 'final_path' => 'lib/A.php', 'lines_added' => 0, 'lines_removed' => 0]]]);

        self::assertSame(['lib/A.php', 'src/A.php'], EditReceipt::fromBundle($this->root)->repositoryPaths());
    }

    public function testAMissingUnsupportedOrMalformedReceiptFailsClosed(): void
    {
        $this->assertRefused('No agent-edit receipt');
        $this->writeReceipt(['schema_version' => '2.0']);
        $this->assertRefused('Unsupported agent-edit receipt schema_version');
        $this->writeReceipt(['changed_files' => ['src/A.php', 7]]);
        $this->assertRefused('Malformed agent-edit receipt');
        $this->writeReceipt(['planned_changes' => [['change' => 'modify']]]);
        $this->assertRefused('Malformed agent-edit receipt');
        $this->writeReceipt(['map_root' => ['sub']]);
        $this->assertRefused('Malformed agent-edit receipt');
    }

    public function testAnUnknownChangedFileSourceIsNotTreatedAsGitEvidence(): void
    {
        $this->writeReceipt(['map_root' => 'sub', 'changed_files' => ['src/A.php'], 'changed_files_source' => 'map_manifest_dif']);
        $this->assertRefused('changed_files_source');
    }

    public function testAPathThatCouldLeaveItsRootIsRefused(): void
    {
        foreach ([
            ['changed_files' => ['/tmp/A.php']],
            ['changed_files' => ['src/../../A.php']],
            ['changed_files' => ['C:/A.php']],
            ['map_root' => '../outside', 'changed_files' => ['src/A.php'], 'changed_files_source' => MapManifestEvidence::SOURCE],
            ['planned_changes' => [['path' => 'src/A.php', 'change' => 'move', 'final_path' => '/lib/A.php', 'lines_added' => 0, 'lines_removed' => 0]]],
        ] as $fields) {
            $this->writeReceipt($fields);
            $this->assertRefused('Malformed agent-edit receipt');
        }
    }

    public function testAPresentFieldOfTheWrongTypeIsRefusedNotDefaulted(): void
    {
        foreach ([
            ['planned_changes' => [['path' => 'src/A.php', 'change' => 7, 'lines_added' => 0, 'lines_removed' => 0]]],
            ['planned_changes' => [['path' => 'src/A.php', 'change' => 'modify', 'lines_added' => '10', 'lines_removed' => 0]]],
            ['plan' => 'class_move_plan'],
            ['plan' => ['type' => ['class_move_plan']]],
            ['runner' => ['exit_code' => '0']],
        ] as $fields) {
            $this->writeReceipt($fields);
            $this->assertRefused('Malformed agent-edit receipt');
        }
    }

    public function testABundleWithAnUnfinishedPublicationMustBeRecoveredFirst(): void
    {
        $this->writeReceipt([]);
        file_put_contents($this->root . '/' . PublicationJournal::FILE, '{}');

        try {
            EditReceipt::fromBundle($this->root);
            self::fail('a bundle with a pending publication journal was read');
        } catch (EditFailure $failure) {
            self::assertSame(FailureCode::RecoveryRequired, $failure->failureCode());
            self::assertStringContainsString('agent-edit recover --bundle=', $failure->getMessage());
        }
    }

    private function assertRefused(string $message): void
    {
        try {
            EditReceipt::fromBundle($this->root);
            self::fail('the receipt was read: ' . $message);
        } catch (RuntimeException $failure) {
            self::assertStringContainsString($message, $failure->getMessage());
        }
    }

    /** @param array<string, mixed> $fields */
    private function writeReceipt(array $fields): void
    {
        file_put_contents($this->root . '/' . EditEngine::RECEIPT_FILE, json_encode($fields + [
            'schema_version' => '1.0',
            'status' => 'runner_succeeded',
            'plan' => ['type' => 'class_move_plan', 'target_id' => 'class:A'],
            'runner' => ['exit_code' => 0],
            'changed_files' => [],
            'changed_files_source' => 'git_status_diff',
        ], JSON_THROW_ON_ERROR));
    }

    private function applyRename(string $project, bool $dryRun): EditReceipt
    {
        mkdir($project . '/src', 0o775, true);
        file_put_contents($project . '/src/Service.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Demo;\n\nfinal class Service\n{\n    public function oldName(): void\n    {\n    }\n}\n");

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

        return (new EditEngine())->applyWithReceipt(new ApplyRequest(
            repositoryRoot: $this->root,
            planPath: $project . '/plan.json',
            mapIndexPath: $project . '/map.json',
            mapRoot: $project,
            outputDirectory: $this->root . '/.agent-edit/receipts/rename',
            label: 'rename',
            dryRun: $dryRun,
        ));
    }
}
