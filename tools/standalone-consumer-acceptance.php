<?php

declare(strict_types=1);

/**
 * Installed-consumer acceptance for ticket-free standalone use (voku/agent-edit#91).
 *
 * Creates a fresh Git PHP project, installs agent-edit through Composer (its agent-map dependency comes
 * transitively; agent-loop is never installed) and drives only the installed `vendor/bin` entry points:
 *
 *   agent-map build -> agent-map <kind>-plan -> agent-edit apply --dry-run -> apply -> map rebuild -> verify
 *
 * It complements tools/map-edit-dogfood.php, which runs agent-edit from this checkout: the mutation engine is
 * already covered there and in tests/, so this file only proves the published-package consumer path.
 *
 * Usage: php tools/standalone-consumer-acceptance.php [options]
 *
 *   --edit-version=CONSTRAINT  published agent-edit to install from Packagist (default: latest stable)
 *   --candidate=DIR            install agent-edit from a copy of DIR (a checkout) instead of Packagist
 *   --phpstan-path=DIR         install phpstan/phpstan from a tagged local clone (networks without dist access)
 *   --no-phpstan               skip the PHPStan-backed method rename
 *   --keep                     keep the consumer directory and print its path
 */

$options = ['edit-version' => '', 'candidate' => '', 'phpstan-path' => '', 'no-phpstan' => false, 'keep' => false];
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/\A--([a-z-]+)(?:=(.*))?\z/', $argument, $match) !== 1 || !array_key_exists($match[1], $options)) {
        fwrite(STDERR, "Unknown argument: {$argument}\n");
        exit(2);
    }
    $options[$match[1]] = is_bool($options[$match[1]]) ? true : ($match[2] ?? '');
}

$steps = [];

/** @return array{0: int, 1: string} */
function run(string $dir, string $command): array
{
    global $steps;
    $started = microtime(true);
    $lines = [];
    exec('cd ' . escapeshellarg($dir) . ' && ' . $command . ' 2>&1', $lines, $code);
    $seconds = microtime(true) - $started;
    $steps[] = [$command, $code, $seconds];
    printf("     [rc=%d %.2fs] %s\n", $code, $seconds, $command);

    return [$code, implode("\n", $lines)];
}

function fail(string $message): never
{
    fwrite(STDERR, "FAIL {$message}\n");
    exit(1);
}

function must(string $dir, string $command): string
{
    [$code, $out] = run($dir, $command);
    if ($code !== 0) {
        fail("{$command} exited {$code}:\n{$out}");
    }

    return $out;
}

function refuses(string $dir, string $command, string $needle): void
{
    [$code, $out] = run($dir, $command);
    if ($code === 0 || !str_contains($out, $needle)) {
        fail("{$command} should have refused with '{$needle}' but exited {$code}:\n{$out}");
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fail($message);
    }
}

/** @return array<string, string> relative path => sha256 of every source file */
function sourceHashes(string $dir): array
{
    $hashes = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $hashes[substr((string) $file, strlen($dir) + 1)] = (string) hash_file('sha256', (string) $file);
    }
    ksort($hashes);

    return $hashes;
}

/** @return array<string, mixed> */
function json(string $raw, string $what): array
{
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        fail("{$what} is not a JSON object:\n{$raw}");
    }

    return $decoded;
}

/** The loop boundary: nothing from agent-loop may be installed or created by standalone use. */
function assertNoLoop(string $dir): void
{
    check(!is_dir($dir . '/vendor/voku/agent-loop'), 'voku/agent-loop was installed into the consumer.');
    check(!file_exists($dir . '/.agent-loop'), 'A .agent-loop directory appeared in the consumer.');
    check(!file_exists($dir . '/bin/agent-loop') && !file_exists($dir . '/vendor/bin/agent-loop'), 'An agent-loop binary appeared in the consumer.');
}

function write(string $dir, string $path, string $content): void
{
    @mkdir(dirname($dir . '/' . $path), 0o775, true);
    file_put_contents($dir . '/' . $path, $content);
}

function php(string $namespace, string $body): string
{
    return "<?php\n\ndeclare(strict_types=1);\n\nnamespace {$namespace};\n\n{$body}\n";
}

$consumer = sys_get_temp_dir() . '/agent-edit-consumer-' . bin2hex(random_bytes(6));
mkdir($consumer, 0o775, true);
$consumer = (string) realpath($consumer);
register_shutdown_function(static function () use ($consumer, $options): void {
    if ($options['keep']) {
        echo "consumer kept: {$consumer}\n";

        return;
    }
    exec('rm -rf ' . escapeshellarg($consumer));
});

// --- A fresh Git PHP project ---------------------------------------------------------------------------------
$composer = ['name' => 'acme/standalone-consumer', 'type' => 'project', 'autoload' => ['psr-4' => ['Acme\\' => 'src/']], 'require' => ['php' => '^8.3']];
$editConstraint = $options['edit-version'];
if ($options['candidate'] !== '') {
    $candidate = realpath($options['candidate']);
    check(is_string($candidate) && is_file($candidate . '/composer.json'), '--candidate must be an agent-edit checkout.');
    $composer['repositories'][] = ['type' => 'path', 'url' => $candidate, 'options' => ['symlink' => false, 'versions' => ['voku/agent-edit' => '99.0.0']]];
    $editConstraint = '99.0.0';
}
$phpstanConstraint = '';
if ($options['phpstan-path'] !== '') {
    $phpstanPath = realpath($options['phpstan-path']);
    check(is_string($phpstanPath) && is_file($phpstanPath . '/composer.json'), '--phpstan-path must be a phpstan/phpstan clone.');
    $phpstanConstraint = trim((string) shell_exec('git -C ' . escapeshellarg($phpstanPath) . ' describe --tags --exact-match 2>/dev/null'));
    check($phpstanConstraint !== '', '--phpstan-path must be checked out at a release tag.');
    $composer['repositories'][] = ['type' => 'path', 'url' => $phpstanPath, 'options' => ['symlink' => false, 'versions' => ['phpstan/phpstan' => $phpstanConstraint]]];
}
write($consumer, 'composer.json', json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
write($consumer, '.gitignore', "/vendor/\n/.agent-map/\n/.agent-edit/\n/*.plan.json\n");
write($consumer, 'src/Billing/InvoiceNumber.php', php('Acme\Billing', "final class InvoiceNumber\n{\n    public function __construct(private readonly int \$value)\n    {\n    }\n\n    public function format(): string\n    {\n        return sprintf('INV-%06d', \$this->value);\n    }\n}"));
write($consumer, 'src/Shop/Checkout.php', php('Acme\Shop', "use Acme\\Billing\\InvoiceNumber;\n\nfinal class Checkout\n{\n    public function invoice(int \$n): string\n    {\n        \$number = new InvoiceNumber(\$n);\n\n        return \$number->format();\n    }\n}"));
write($consumer, 'src/Shop/Basket.php', php('Acme\Shop', "final class Basket\n{\n    public function total(): int\n    {\n        return 0;\n    }\n}"));
write($consumer, 'src/Shop/BasketPrinter.php', php('Acme\Shop', "final class BasketPrinter\n{\n    /** @param Basket \$basket the basket to print */\n    public function print(\$basket): string\n    {\n        return (string) \$basket->total();\n    }\n}"));
must($consumer, 'git init -q . && git add -A && git -c user.email=consumer@example.invalid -c user.name=consumer commit -qm "fresh consumer"');

echo "== install\n";
must($consumer, 'composer require --dev --no-interaction --no-progress ' . escapeshellarg('voku/agent-edit' . ($editConstraint !== '' ? ':' . $editConstraint : '')));
assertNoLoop($consumer);
$lock = json((string) file_get_contents($consumer . '/composer.lock'), 'composer.lock');
$installed = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    $installed[$package['name']] = $package['version'] . ' (' . substr((string) ($package['source']['reference'] ?? $package['dist']['reference'] ?? 'no reference'), 0, 12) . ')';
}
check(isset($installed['voku/agent-edit'], $installed['voku/agent-map']), 'agent-edit and its agent-map dependency must both be installed.');
check(!isset($installed['voku/agent-loop']), 'agent-loop must not be a dependency of a standalone consumer.');
echo '     source=' . ($options['candidate'] !== '' ? 'candidate checkout (path repository copy)' : 'published Packagist release') . "\n";
echo "     voku/agent-edit {$installed['voku/agent-edit']}\n     voku/agent-map {$installed['voku/agent-map']}\n     PHP " . PHP_VERSION . "\n";

$map = 'vendor/bin/agent-map';
$edit = 'vendor/bin/agent-edit';
$structural = "{$map} build --root=. --paths=src --backend=structural --out=.agent-map/php-symbols.json";

// --- 1. Structural class rename, no --task: the receipt label is derived from the plan bytes ----------------------
echo "== class-rename-without-task\n";
must($consumer, $structural);
must($consumer, "{$map} class-rename-plan 'Acme\\Billing\\InvoiceNumber' 'Acme\\Billing\\InvoiceId' --format=json > rename.plan.json");
$label = 'plan-' . substr((string) hash_file('sha256', $consumer . '/rename.plan.json'), 0, 12);
$before = sourceHashes($consumer);
$dry = json(must($consumer, "{$edit} apply rename.plan.json --dry-run --format=json"), 'dry-run output');
check(($dry['status'] ?? null) === 'prepared' && sourceHashes($consumer) === $before, 'The dry-run must prepare a bundle and change no source.');
$applied = json(must($consumer, "{$edit} apply rename.plan.json --format=json"), 'apply output');
$bundle = (string) ($applied['bundle'] ?? '');
check($bundle === $consumer . '/.agent-edit/receipts/' . $label, "The receipt bundle must be .agent-edit/receipts/{$label} (sha256 prefix of the plan); got {$bundle}.");
check(($applied['next_action'] ?? null) === 'refresh_map_then_verify', 'apply must name the next action.');
check(!is_file($consumer . '/src/Billing/InvoiceNumber.php') && is_file($consumer . '/src/Billing/InvoiceId.php'), 'The class file must move with the rename.');
check(str_contains((string) file_get_contents($consumer . '/src/Shop/Checkout.php'), "use Acme\\Billing\\InvoiceId;\n") && str_contains((string) file_get_contents($consumer . '/src/Shop/Checkout.php'), 'new InvoiceId($n)'), 'The cross-file references must be rewritten.');
$after = sourceHashes($consumer);
check($after['src/Shop/Basket.php'] === $before['src/Shop/Basket.php'], 'An unrelated file must stay byte-identical.');
refuses($consumer, "{$edit} verify --bundle=" . escapeshellarg($bundle), 'stale');
must($consumer, $structural);
$verified = json(must($consumer, "{$edit} verify --bundle=" . escapeshellarg($bundle) . ' --format=json'), 'verify output');
check(($verified['status'] ?? null) === 'passed' && ($verified['result']['plan']['sha256'] ?? null) === 'sha256:' . hash_file('sha256', $consumer . '/rename.plan.json'), 'verify must pass against the actual receipt and bind the applied plan.');
must($consumer, 'php -l src/Billing/InvoiceId.php && php -l src/Shop/Checkout.php');
assertNoLoop($consumer);
echo "ok   class-rename-without-task ({$label})\n";

// --- 2. Fail-closed: stale, review_required and blocked plans change no source -------------------------------------
echo "== refusals-leave-source-unchanged\n";
must($consumer, "{$map} class-rename-plan 'Acme\\Shop\\Checkout' 'Acme\\Shop\\Payment' --format=json > stale.plan.json");
$checkout = (string) file_get_contents($consumer . '/src/Shop/Checkout.php');
file_put_contents($consumer . '/src/Shop/Checkout.php', $checkout . "\n// edited after planning\n");
$before = sourceHashes($consumer);
refuses($consumer, "{$edit} apply stale.plan.json --dry-run", '[ERROR]');
refuses($consumer, "{$edit} apply stale.plan.json", '[ERROR]');
check(sourceHashes($consumer) === $before, 'A stale plan must not change source.');
file_put_contents($consumer . '/src/Shop/Checkout.php', $checkout);

must($consumer, $structural);
run($consumer, "{$map} class-rename-plan 'Acme\\Shop\\Basket' 'Acme\\Shop\\Cart' --format=json > review.plan.json");
check((json((string) file_get_contents($consumer . '/review.plan.json'), 'review plan')['status'] ?? null) === 'review_required', 'A PHPDoc-only reference must make the class rename review_required.');
$before = sourceHashes($consumer);
refuses($consumer, "{$edit} apply review.plan.json", '[ERROR]');
check(sourceHashes($consumer) === $before, 'A review_required plan must not change source.');

run($consumer, "{$map} rename-plan 'Acme\\Shop\\Basket::total' sum --format=json > blocked.plan.json");
check((json((string) file_get_contents($consumer . '/blocked.plan.json'), 'blocked plan')['status'] ?? null) === 'blocked', 'A method rename on a structural-only Map must be blocked.');
refuses($consumer, "{$edit} apply blocked.plan.json --task blocked-rename", 'blocked');
check(sourceHashes($consumer) === $before, 'A blocked plan must not change source.');
// A refused real apply keeps a runner_failed receipt as evidence of the attempt; it can never verify.
check((json((string) file_get_contents($consumer . '/.agent-edit/receipts/blocked-rename/execution.json'), 'refusal receipt')['status'] ?? null) === 'runner_failed', 'A refused apply must record runner_failed.');
refuses($consumer, "{$edit} verify --bundle=.agent-edit/receipts/blocked-rename", '[ERROR]');
echo "ok   refusals-leave-source-unchanged\n";

// --- 3. Map-free direct edit: no index exists at all ------------------------------------------------------------------
echo "== direct-edit-without-map\n";
must($consumer, 'rm -rf .agent-map');
$direct = json(must($consumer, "{$edit} edit src/Billing/InvoiceId.php --find 'INV-%06d' --replace 'INV-%08d' --format=json"), 'direct edit output');
check(!file_exists($consumer . '/.agent-map'), 'A direct edit must not build a Map.');
check(str_contains((string) file_get_contents($consumer . '/src/Billing/InvoiceId.php'), 'INV-%08d'), 'The direct edit must be applied.');
$directBundle = (string) ($direct['bundle'] ?? '');
check(preg_match('#/\.agent-edit/receipts/plan-[0-9a-f]{12}\z#', $directBundle) === 1, 'The direct edit must write a plan-hash labelled receipt bundle.');
must($consumer, "{$edit} verify --bundle=" . escapeshellarg($directBundle));
check(!file_exists($consumer . '/.agent-map'), 'Verifying a direct edit must not need a Map.');
assertNoLoop($consumer);
echo "ok   direct-edit-without-map\n";

// --- 4. PHPStan-backed cross-file method rename under an explicit receipt label that names no ticket ----------------
if ($options['no-phpstan']) {
    echo "skip method-rename-explicit-label (--no-phpstan)\n";
} else {
    echo "== method-rename-explicit-label\n";
    must($consumer, 'composer require --dev --no-interaction --no-progress ' . escapeshellarg('phpstan/phpstan' . ($phpstanConstraint !== '' ? ':' . $phpstanConstraint : '')));
    $semantic = "{$map} build --root=. --paths=src --out=.agent-map/php-symbols.json";
    must($consumer, $semantic);
    must($consumer, "{$map} rename-plan 'Acme\\Billing\\InvoiceId::format' render --format=json > method.plan.json");
    $plan = json((string) file_get_contents($consumer . '/method.plan.json'), 'method plan');
    check(($plan['status'] ?? null) === 'safe' && str_contains((string) ($plan['provenance']['backend'] ?? ''), 'phpstan'), 'The method rename plan must be safe and PHPStan-backed.');
    must($consumer, "{$edit} apply method.plan.json --dry-run --task rename-format");
    $text = must($consumer, "{$edit} apply method.plan.json --task rename-format");
    check(str_contains($text, '.agent-edit/receipts/rename-format'), 'apply must print the receipt bundle it wrote.');
    must($consumer, $semantic);
    must($consumer, "{$edit} verify --bundle=.agent-edit/receipts/rename-format");
    check(str_contains((string) file_get_contents($consumer . '/src/Shop/Checkout.php'), '$number->render()') && str_contains((string) file_get_contents($consumer . '/src/Billing/InvoiceId.php'), 'function render()'), 'The declaration and its cross-file caller must both be renamed.');
    assertNoLoop($consumer);
    echo "ok   method-rename-explicit-label\n";
}

$total = array_sum(array_column($steps, 2));
$toolSteps = array_filter($steps, static fn (array $step): bool => str_starts_with($step[0], 'vendor/bin/'));
printf("== summary\n     %d commands, %.2fs total; %d agent-map/agent-edit invocations, %.2fs\n", count($steps), $total, count($toolSteps), array_sum(array_column($toolSteps, 2)));
echo "     no agent-loop package, binary or state directory; no task, card or Contract was created\n";
