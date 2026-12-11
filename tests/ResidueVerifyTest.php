<?php

declare(strict_types=1);

namespace voku\AgentEdit\Tests;

use PHPUnit\Framework\TestCase;
use voku\AgentEdit\Cli\CliApplication;
use voku\AgentEdit\Cli\VerifyCommand;
use voku\AgentEdit\EditEngine;
use voku\AgentEdit\Failure\InvalidInputFailure;
use voku\AgentEdit\Receipt\ApplyRequest;
use voku\AgentEdit\Tests\Support\CachedAgentMapBuilder;
use voku\AgentEdit\Verify\ResidueCheck;
use voku\AgentMap\Index\IndexWriter;

/** The PHP rename is proven; Markdown and template mentions of the old name are residue that keeps verify `incomplete`. */
final class ResidueVerifyTest extends TestCase
{
    private string $root;
    private string $mapPath;
    private string $planPath;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-edit-residue-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/src', 0o775, true);
        mkdir($this->root . '/templates', 0o775, true);
        file_put_contents($this->root . '/src/Service.php', "<?php\n\ndeclare(strict_types=1);\n\nnamespace Demo;\n\nfinal class Service\n{\n    public function oldName(): void\n    {\n    }\n}\n");
        file_put_contents($this->root . '/README.md', "Call `Service::oldName()` to start.\n");
        file_put_contents($this->root . '/CHANGELOG.md', "- added `Service::oldName()`\n");
        file_put_contents($this->root . '/templates/page.html.twig', "{{ service.oldName() }}\n");

        $map = CachedAgentMapBuilder::build($this->root, ['src'], []);
        $this->mapPath = $this->root . '/map.json';
        (new IndexWriter())->write($map, $this->mapPath);
        $file = $map->file('src/Service.php');
        self::assertNotNull($file);
        $start = strpos((string) file_get_contents($this->root . '/src/Service.php'), 'oldName');
        self::assertIsInt($start);
        $target = 'method:Demo\\Service::oldName';
        $this->planPath = $this->root . '/plan.json';
        file_put_contents($this->planPath, json_encode([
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
        exec('cd ' . escapeshellarg($this->root) . ' && git init -q . && printf "map.json\\nplan.json\\n.agent-edit/\\n" > .gitignore && git add -A && git -c user.email=t@example.invalid -c user.name=t commit -qm init', $out, $exit);
        self::assertSame(0, $exit, implode("\n", $out));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testRemainingMentionsKeepAnOtherwisePassedVerificationIncomplete(): void
    {
        $result = $this->applyAndVerify('RES-OPEN');

        self::assertSame('incomplete', $result['status']);
        self::assertSame('passed', $result['checks']['target_absent'] ?? 'passed');
        self::assertSame('open', $result['residue']['status']);
        self::assertSame(2, $result['residue']['open']);
        self::assertSame(1, $result['residue']['historical']);
        self::assertSame(['README.md', 'templates/page.html.twig'], array_column($result['residue']['references'], 'path'));
        self::assertSame('incomplete', json_decode((string) file_get_contents($this->root . '/.agent-edit/receipts/RES-OPEN/' . EditEngine::VERIFICATION_FILE), true)['status']);
    }

    public function testAnAcceptedResidueRecordsItsReasonAndDoesNotBlock(): void
    {
        $result = $this->applyAndVerify('RES-ACCEPT', 'tracked in the docs follow-up');

        self::assertSame('passed', $result['status']);
        self::assertSame('accepted', $result['residue']['status']);
        self::assertSame('tracked in the docs follow-up', $result['residue']['disposition']);
        self::assertSame(2, $result['residue']['open']);
    }

    public function testFixingTheMentionsClearsTheResidue(): void
    {
        $engine = new EditEngine();
        $engine->applyWithReceipt($this->request('RES-FIX'));
        file_put_contents($this->root . '/README.md', "Call `Service::newName()` to start.\n");
        file_put_contents($this->root . '/templates/page.html.twig', "{{ service.newName() }}\n");
        $this->refreshMap();
        $result = $engine->verify($this->root, '.agent-edit/receipts/RES-FIX', $this->mapPath);

        self::assertSame('passed', $result['status']);
        self::assertSame('clear', $result['residue']['status']);
        self::assertSame(0, $result['residue']['open']);
        self::assertSame(1, $result['residue']['historical'], 'the changelog mention is history, not residue');
    }

    public function testClassRemovalReportsRemainingMentionsOfTheRemovedClass(): void
    {
        file_put_contents($this->root . '/README.md', "Use `Demo\\Service` for everything.\n");
        $result = (new ResidueCheck())->apply(['status' => 'passed', 'checks' => []], ['type' => 'class_removal_plan', 'target_id' => 'class:Demo\\Service'], $this->root, null);

        self::assertSame('incomplete', $result['status']);
        self::assertSame('open', $result['residue']['status']);
        self::assertContains('README.md', array_column($result['residue']['references'], 'path'));
    }

    public function testManyHistoricalMentionsNeitherHideNorFakeOpenResidue(): void
    {
        // Regression: the scanner lists at most 200 references in path order and `CHANGELOG.md` sorts first, so 250
        // historical mentions filled the list: residue read `open: 0` yet stayed `open` because it was truncated.
        unlink($this->root . '/README.md');
        unlink($this->root . '/templates/page.html.twig');
        file_put_contents($this->root . '/CHANGELOG.md', str_repeat("- changed `Demo\\Service`\n", 250));
        $plan = ['type' => 'class_removal_plan', 'target_id' => 'class:Demo\\Service'];

        $clear = (new ResidueCheck())->apply(['status' => 'passed'], $plan, $this->root, null);
        self::assertSame('passed', $clear['status']);
        self::assertSame(['clear', 0, 250, false], [$clear['residue']['status'], $clear['residue']['open'], $clear['residue']['historical'], $clear['residue']['truncated']]);

        file_put_contents($this->root . '/templates/page.html.twig', "{{ constant('Demo\\\\Service::X') }}\n");
        $open = (new ResidueCheck())->apply(['status' => 'passed'], $plan, $this->root, null);
        self::assertSame('incomplete', $open['status']);
        self::assertSame(['open', 1, 250], [$open['residue']['status'], $open['residue']['open'], $open['residue']['historical']]);
        self::assertSame('templates/page.html.twig', $open['residue']['references'][0]['path']);
    }

    public function testTheListIsCappedButTheOpenCountIsNot(): void
    {
        file_put_contents($this->root . '/README.md', str_repeat("Use `Demo\\Service` here.\n", 60));

        $result = (new ResidueCheck())->apply(['status' => 'passed'], ['type' => 'class_removal_plan', 'target_id' => 'class:Demo\\Service'], $this->root, null);

        self::assertSame(60, $result['residue']['open']);
        self::assertCount(50, $result['residue']['references']);
        self::assertTrue($result['residue']['truncated']);
    }

    public function testPlanTypesWithoutADeclaredSymbolPassThroughUnchanged(): void
    {
        $result = ['status' => 'passed', 'checks' => []];

        self::assertSame($result, (new ResidueCheck())->apply($result, ['type' => 'property_removal_plan', 'target_id' => 'property:Demo\\Service::$x'], $this->root, null));
        self::assertSame($result, (new ResidueCheck())->apply($result, [], $this->root, null));
    }

    public function testTheCliExplainsOpenResidueExitsThreeAndAcceptsAReason(): void
    {
        (new EditEngine())->applyWithReceipt($this->request('RES-CLI'));
        $this->refreshMap();

        ob_start();
        $exit = (new CliApplication($this->root))->run(['agent-edit', 'verify', '--bundle=.agent-edit/receipts/RES-CLI', '--map-index=' . $this->mapPath]);
        $output = (string) ob_get_clean();

        self::assertSame(3, $exit);
        self::assertStringContainsString('verification: incomplete (residue_open: 2 non-historical', $output);
        self::assertStringContainsString('- residue: open (open 2, historical 1)', $output);
        self::assertStringContainsString('README.md:1 [class_member_qualified] Service::oldName', $output);

        ob_start();
        $accepted = (new CliApplication($this->root))->run(['agent-edit', 'verify', '--bundle=.agent-edit/receipts/RES-CLI', '--map-index=' . $this->mapPath, '--accept-residue=docs follow-up']);
        $acceptedOutput = (string) ob_get_clean();

        self::assertSame(0, $accepted);
        self::assertStringContainsString('- residue: accepted', $acceptedOutput);
    }

    public function testAMentionInAnUnchangedProjectionIsExcludedWhileTheSameMentionInProjectDocsBlocks(): void
    {
        // An installed skill copy and the project's own docs mention the old symbol the same way. Only the caller can
        // prove the skill is an unchanged package copy; its mention must not block, the project doc's still must (voku/agent-loop#1710).
        $this->commitSkillCopy("Call `Service::oldName()` to start.\n");
        $engine = new EditEngine();
        $engine->applyWithReceipt($this->request('RES-PROJ'));
        $this->refreshMap();

        $blocked = $engine->verify($this->root, '.agent-edit/receipts/RES-PROJ', $this->mapPath, '.', null, ['.claude/skills/review/']);

        self::assertSame('incomplete', $blocked['status']);
        self::assertSame(['open', 2, 1], [$blocked['residue']['status'], $blocked['residue']['open'], $blocked['residue']['excluded']]);
        self::assertSame(['README.md', 'templates/page.html.twig'], array_column($blocked['residue']['references'], 'path'));
        self::assertSame(['.claude/skills/review'], $blocked['residue']['unchanged_projections']);

        file_put_contents($this->root . '/README.md', "Call `Service::newName()` to start.\n");
        file_put_contents($this->root . '/templates/page.html.twig', "{{ service.newName() }}\n");
        $clear = $engine->verify($this->root, '.agent-edit/receipts/RES-PROJ', $this->mapPath, '.', null, ['.claude/skills/review']);

        self::assertSame('passed', $clear['status']);
        self::assertSame(['clear', 0, 1], [$clear['residue']['status'], $clear['residue']['open'], $clear['residue']['excluded']]);

        $unproven = $engine->verify($this->root, '.agent-edit/receipts/RES-PROJ', $this->mapPath);

        self::assertSame('incomplete', $unproven['status'], 'without the caller\'s proof the skill copy is ordinary residue');
        self::assertSame(['.claude/skills/review/rules/flow.md'], array_column($unproven['residue']['references'], 'path'));
        self::assertArrayNotHasKey('excluded', $unproven['residue']);
    }

    public function testTheVerifyCommandTakesUnchangedProjectionsOnlyFromItsEmbeddingHost(): void
    {
        $this->commitSkillCopy("Call `Service::oldName()` to start.\n");
        file_put_contents($this->root . '/README.md', "Call `Service::newName()` to start.\n");
        file_put_contents($this->root . '/templates/page.html.twig', "{{ service.newName() }}\n");
        exec('cd ' . escapeshellarg($this->root) . ' && git -c user.email=t@example.invalid -c user.name=t commit -qam docs');
        (new EditEngine())->applyWithReceipt($this->request('RES-HOST'));
        $this->refreshMap();

        ob_start();
        $exit = (new VerifyCommand($this->root, new EditEngine(), ['.claude/skills/review']))->run(['--bundle=.agent-edit/receipts/RES-HOST', '--map-index=' . $this->mapPath]);
        $output = (string) ob_get_clean();

        self::assertSame(0, $exit, $output);
        self::assertStringContainsString('- residue: clear (open 0, historical 1, excluded in unchanged projections 1)', $output);

        ob_start();
        $optionExit = (new VerifyCommand($this->root))->run(['--bundle=.agent-edit/receipts/RES-HOST', '--map-index=' . $this->mapPath, '--unchanged-projection=.claude/skills/review']);
        ob_end_clean();

        self::assertSame(2, $optionExit, 'there is no CLI option to exclude residue');
    }

    public function testAnUnchangedProjectionMustBeRepositoryRelative(): void
    {
        $engine = new EditEngine();
        $engine->applyWithReceipt($this->request('RES-PATH'));
        $this->refreshMap();

        foreach (['/etc', '../outside', 'docs/../README.md', ''] as $path) {
            try {
                $engine->verify($this->root, '.agent-edit/receipts/RES-PATH', $this->mapPath, '.', null, [$path]);
                self::fail('accepted unchanged projection path: ' . $path);
            } catch (InvalidInputFailure) {
                self::assertFileDoesNotExist($this->root . '/.agent-edit/receipts/RES-PATH/' . EditEngine::VERIFICATION_FILE);
            }
        }
    }

    private function commitSkillCopy(string $content): void
    {
        mkdir($this->root . '/.claude/skills/review/rules', 0o775, true);
        file_put_contents($this->root . '/.claude/skills/review/rules/flow.md', $content);
        exec('cd ' . escapeshellarg($this->root) . ' && git add -A && git -c user.email=t@example.invalid -c user.name=t commit -qm skill', $out, $exit);
        self::assertSame(0, $exit, implode("\n", $out));
    }

    /** @return array<string, mixed> */
    private function applyAndVerify(string $label, ?string $accept = null): array
    {
        $engine = new EditEngine();
        $engine->applyWithReceipt($this->request($label));
        $this->refreshMap();

        return $engine->verify($this->root, '.agent-edit/receipts/' . $label, $this->mapPath, '.', $accept);
    }

    private function refreshMap(): void
    {
        (new IndexWriter())->write(CachedAgentMapBuilder::build($this->root, ['src'], []), $this->mapPath);
    }

    private function request(string $label): ApplyRequest
    {
        return new ApplyRequest(
            repositoryRoot: $this->root,
            planPath: $this->planPath,
            mapIndexPath: $this->mapPath,
            mapRoot: $this->root,
            outputDirectory: $this->root . '/.agent-edit/receipts/' . $label,
            label: $label,
        );
    }
}
