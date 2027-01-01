<?php

declare(strict_types=1);

namespace voku\AgentEdit\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use voku\AgentEdit\Apply\RenamePlanApplier;
use voku\AgentEdit\Capability\CapabilityRegistry;
use voku\AgentEdit\Failure\EditFailure;
use voku\AgentMap\Index\AgentMapIndex;
use voku\AgentMap\Index\AnalysisFingerprint;
use voku\AgentMap\Index\FileEntry;

/** agent-map also plans the rename of a function that is not PHP, with the places that the tool of its language found. */
final class RenameInAnotherLanguageTest extends TestCase
{
    /** The string is an opening tag for PHP, whose syntax check would read what follows as PHP. */
    private const string CART = "namespace shop\n\nfn total(n: i64) -> i64 { n * 2 }\n\nfn tag() -> str { \"<?php \${total(1)}\" }\n";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/agent-edit-language-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/app', 0o775, true);
        $this->root = (string) realpath($this->root);
        file_put_contents($this->root . '/app/cart.blood', self::CART);
        file_put_contents($this->root . '/app/Cart.php', "<?php\nfunction total(): int { return 1; }\n");
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    public function testItNeedsNeitherPhpStanNorTheSyntaxCheckOfPhp(): void
    {
        $map = $this->map();
        $result = (new RenamePlanApplier())->apply(
            $this->plan($map, 'function:app/cart.blood#total', 'app/cart.blood', ['sum', 'shop.sum']),
            $map,
            $this->root,
        );

        self::assertSame('runner_succeeded', $result->status);
        self::assertStringEqualsFile($this->root . '/app/cart.blood', "namespace shop\n\nfn sum(n: i64) -> i64 { n * 2 }\n\nfn tag() -> str { \"<?php \${shop.sum(1)}\" }\n");
    }

    public function testSuchAPlanCannotEditPhp(): void
    {
        $map = $this->map();

        try {
            (new RenamePlanApplier())->apply($this->plan($map, 'function:app/cart.blood#total', 'app/Cart.php', ['sum']), $map, $this->root);
            self::fail('The plan was applied.');
        } catch (EditFailure $failure) {
            self::assertSame('A rename in another language cannot edit the PHP file app/Cart.php.', $failure->getMessage());
        }
    }

    public function testALinkThatReplacedTheFileIsRefused(): void
    {
        file_put_contents($this->root . '/app/Cart.php', self::CART);
        $map = $this->map();
        $plan = $this->plan($map, 'function:app/cart.blood#total', 'app/cart.blood', ['sum', 'sum']);
        unlink($this->root . '/app/cart.blood');
        symlink('Cart.php', $this->root . '/app/cart.blood');

        try {
            (new RenamePlanApplier())->preflight($plan, $map, $this->root);
            self::fail('The plan was accepted.');
        } catch (EditFailure $failure) {
            self::assertSame('app/cart.blood is a link to another file now; rebuild the map and plan again.', $failure->getMessage());
        }
    }

    public function testThePathCanHaveAComma(): void
    {
        rename($this->root . '/app/cart.blood', $this->root . '/app/cart,v2.blood');
        $map = $this->map('app/cart,v2.blood');
        $plan = $this->plan($map, 'function:app/cart,v2.blood#total', 'app/cart,v2.blood', ['sum', 'sum']);

        self::assertSame('runner_succeeded', (new RenamePlanApplier())->apply($plan, $map, $this->root)->status);
    }

    public function testOnlyAFunctionCanBeOfAnotherLanguage(): void
    {
        $map = $this->map();
        foreach (['class_rename_plan' => 'class:app/cart.blood#Cart', 'method_rename_plan' => 'method:app/cart.blood#Cart::total', 'class_constant_rename_plan' => 'class_constant:app/cart.blood#Cart::total'] as $type => $target) {
            $plan = ['type' => $type] + $this->plan($map, $target, 'app/cart.blood', ['sum', 'sum']);

            try {
                (new RenamePlanApplier())->preflight($plan, $map, $this->root);
                self::fail('The plan was accepted.');
            } catch (EditFailure $failure) {
                self::assertSame('A ' . $type . ' supports PHP only: ' . $target . '.', $failure->getMessage());
            }
        }
    }

    public function testTheCapabilitySaysThatPhpStanIsForPhp(): void
    {
        $marked = [];
        foreach ((new CapabilityRegistry())->all() as $capability) {
            if ($capability->toArray()['other_languages']) {
                $marked[$capability->planType] = $capability->requiresPhpStan;
            }
        }

        self::assertSame(['function_rename_plan' => true], $marked);
    }

    public function testPhpStillNeedsPhpStan(): void
    {
        $map = $this->map();

        $this->expectException(EditFailure::class);
        $this->expectExceptionMessage('This rename plan requires a PHPStan-backed current map.');
        (new RenamePlanApplier())->apply($this->plan($map, 'function:total', 'app/Cart.php', ['sum']), $map, $this->root);
    }

    private function map(string $blood = 'app/cart.blood'): AgentMapIndex
    {
        $file = fn (string $path, string $language): FileEntry => new FileEntry(
            $path,
            'sha256:' . hash_file('sha256', $this->root . '/' . $path),
            '',
            [],
            'structural_only',
            $language,
        );

        $hash = 'sha256:' . str_repeat('0', 64);

        return new AgentMapIndex(
            '2.1',
            $this->root,
            'blood-declarations+structural-only',
            [$file('app/Cart.php', 'php'), $file($blood, 'blood')],
            fingerprint: new AnalysisFingerprint('none', $hash, $hash, $hash),
        );
    }

    /**
     * @param list<string> $replacements for each `total` of the file, in its order
     * @return array<string, mixed>
     */
    private function plan(AgentMapIndex $map, string $target, string $path, array $replacements): array
    {
        $source = (string) file_get_contents($this->root . '/' . $path);
        $edits = [];
        $at = -1;
        foreach ($replacements as $replacement) {
            $at = (int) strpos($source, 'total', $at + 1);
            $line = substr_count($source, "\n", 0, $at) + 1;
            $edits[] = [
                'path' => $path,
                'source_sha256' => 'sha256:' . hash('sha256', $source),
                'start_file_pos' => $at,
                'end_file_pos' => $at + 4,
                'line_start' => $line,
                'line_end' => $line,
                'expected' => 'total',
                'replacement' => $replacement,
                'role' => 'reference',
                'symbol_id' => $target,
                'resolution' => 'blood_rewrite',
            ];
        }

        return [
            'type' => 'function_rename_plan',
            'contract_version' => '1.0',
            'status' => 'safe',
            'target_id' => $target,
            'provenance' => ['map_digest' => $map->mapDigest(), 'backend' => $map->backend, 'analysis_fingerprint' => $map->fingerprint?->toArray()],
            'edits' => $edits,
            'blind_spots' => [],
            'stale_evidence' => [],
            'blockers' => [],
            'not_observable' => [],
        ];
    }
}
