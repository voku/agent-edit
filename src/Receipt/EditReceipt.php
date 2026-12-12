<?php

declare(strict_types=1);

namespace voku\AgentEdit\Receipt;

use RuntimeException;
use voku\AgentEdit\EditEngine;
use voku\AgentEdit\Failure\EditFailure;
use voku\AgentEdit\Failure\FailureCode;
use voku\AgentEdit\Verify\MapManifestEvidence;

/**
 * Handle to one agent-edit receipt bundle. The persisted `execution.json` is an agent-edit receipt
 * (schema_version 1.0); its name and `task_id`/`runner` fields are kept only for compatibility with hosts
 * that already consume them.
 *
 * Hosts read a persisted receipt with {@see self::fromBundle()} instead of decoding `execution.json` themselves,
 * and ask {@see self::repositoryPaths()} which files it touched: the receipt records paths in more than one frame.
 */
final readonly class EditReceipt
{
    public const string SCHEMA_VERSION = '1.0';

    /** `''` for a receipt without the field; see {@see self::$changedFilesSource} */
    private const array CHANGED_FILE_SOURCES = ['', 'git_status_diff', MapManifestEvidence::SOURCE, 'unavailable'];

    public function __construct(
        public string $status,
        public ?int $exitCode,
        public string $bundleDirectory,
        public string $receiptPath,
        public string $planType,
        public string $targetId,
        /** @var list<array{path: string, change: string, final_path?: string, lines_added: int, lines_removed: int}> what a dry run found it would change, relative to the map root; empty for a real apply */
        public array $plannedChanges = [],
        /** unified diff of `plannedChanges`; only a dry run fills it */
        public string $diff = '',
        /** @var list<string> files the apply was observed to change (git or Map-manifest evidence); empty for a dry run */
        public array $changedFiles = [],
        /** repository-relative map root of a Map plan applied under a nested map root; '' otherwise */
        public string $mapRoot = '',
        /** how `changedFiles` was observed: `git_status_diff` (repository-relative), `map_manifest_diff` (map-root-relative) or `unavailable` */
        public string $changedFilesSource = '',
    ) {
    }

    public function succeeded(): bool
    {
        return in_array($this->status, ['prepared', 'runner_succeeded'], true);
    }

    /**
     * Reads the receipt a bundle holds. Fails closed on a bundle with an unfinished publication (run `recover`
     * first), a missing or unreadable receipt, an unsupported schema_version or changed-file source, a field of the
     * wrong type, or a path that is not repository- or map-root-relative.
     */
    public static function fromBundle(string $bundleDirectory): self
    {
        $bundleDirectory = rtrim($bundleDirectory, '/');
        if (PublicationJournal::exists($bundleDirectory)) {
            throw new EditFailure(sprintf(
                'Bundle %s has an unfinished publication (%s): its sources and evidence may disagree. Run `agent-edit recover --bundle=%s` first.',
                $bundleDirectory,
                PublicationJournal::FILE,
                $bundleDirectory,
            ), FailureCode::RecoveryRequired, ['bundle' => $bundleDirectory]);
        }
        $path = $bundleDirectory . '/' . EditEngine::RECEIPT_FILE;
        $raw = is_file($path) ? file_get_contents($path) : false;
        if (!is_string($raw)) {
            throw new RuntimeException('No agent-edit receipt in ' . $bundleDirectory . '.');
        }
        $receipt = json_decode($raw, true);
        if (!is_array($receipt)) {
            throw new RuntimeException('Unreadable agent-edit receipt: ' . $path);
        }
        if (($receipt['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new RuntimeException('Unsupported agent-edit receipt schema_version in ' . $path . ': ' . var_export($receipt['schema_version'] ?? null, true) . '.');
        }
        $malformed = static fn (string $field): RuntimeException => new RuntimeException('Malformed agent-edit receipt ' . $path . ': ' . $field . '.');
        $plan = $receipt['plan'] ?? [];
        $runner = $receipt['runner'] ?? [];
        if (!is_array($plan) || !is_array($runner)) {
            throw $malformed('plan or runner');
        }
        $status = $receipt['status'] ?? null;
        $exitCode = $runner['exit_code'] ?? null;
        $planType = $plan['type'] ?? '';
        $targetId = $plan['target_id'] ?? '';
        $mapRoot = $receipt['map_root'] ?? '';
        $source = $receipt['changed_files_source'] ?? '';
        if (!is_string($status) || ($exitCode !== null && !is_int($exitCode)) || !is_string($planType) || !is_string($targetId)) {
            throw $malformed('status, runner.exit_code, plan.type or plan.target_id');
        }
        if (!is_string($mapRoot) || ($mapRoot !== '' && !self::isRelativePath($mapRoot))) {
            throw $malformed('map_root');
        }
        if (!in_array($source, self::CHANGED_FILE_SOURCES, true)) {
            throw $malformed('changed_files_source ' . var_export($source, true));
        }

        return new self(
            status: $status,
            exitCode: $exitCode,
            bundleDirectory: $bundleDirectory,
            receiptPath: $path,
            planType: $planType,
            targetId: $targetId,
            plannedChanges: self::plannedChanges($receipt['planned_changes'] ?? [], $malformed),
            changedFiles: self::pathList($receipt['changed_files'] ?? [], $malformed),
            mapRoot: $mapRoot,
            changedFilesSource: $source,
        );
    }

    /**
     * Repository-relative paths the receipt names: the observed changed files of an apply and the planned paths
     * (including a move's `final_path`) of a dry run. Map-root-relative paths are prefixed with the map root.
     *
     * @return list<string>
     */
    public function repositoryPaths(): array
    {
        $prefix = $this->mapRoot === '' ? '' : $this->mapRoot . '/';
        $paths = $this->changedFilesSource === MapManifestEvidence::SOURCE
            ? array_map(static fn (string $path): string => $prefix . $path, $this->changedFiles)
            : $this->changedFiles;
        foreach ($this->plannedChanges as $change) {
            $paths[] = $prefix . $change['path'];
            if (isset($change['final_path'])) {
                $paths[] = $prefix . $change['final_path'];
            }
        }
        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * @param \Closure(string): RuntimeException $malformed
     * @return list<string>
     */
    private static function pathList(mixed $value, \Closure $malformed): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw $malformed('changed_files');
        }
        foreach ($value as $item) {
            if (!is_string($item) || !self::isRelativePath($item)) {
                throw $malformed('changed_files entry ' . var_export($item, true));
            }
        }

        /** @var list<string> $value */
        return $value;
    }

    /**
     * @param \Closure(string): RuntimeException $malformed
     * @return list<array{path: string, change: string, final_path?: string, lines_added: int, lines_removed: int}>
     */
    private static function plannedChanges(mixed $value, \Closure $malformed): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw $malformed('planned_changes');
        }
        $changes = [];
        foreach ($value as $change) {
            if (!is_array($change)) {
                throw $malformed('planned_changes entry');
            }
            $entry = [
                'path' => $change['path'] ?? null,
                'change' => $change['change'] ?? '',
                'lines_added' => $change['lines_added'] ?? 0,
                'lines_removed' => $change['lines_removed'] ?? 0,
            ];
            if (!is_string($entry['path']) || !self::isRelativePath($entry['path']) || !is_string($entry['change'])
                || !is_int($entry['lines_added']) || !is_int($entry['lines_removed'])) {
                throw $malformed('planned_changes entry');
            }
            if (array_key_exists('final_path', $change)) {
                if (!is_string($change['final_path']) || !self::isRelativePath($change['final_path'])) {
                    throw $malformed('planned_changes final_path');
                }
                $entry['final_path'] = $change['final_path'];
            }
            $changes[] = $entry;
        }

        return $changes;
    }

    /** A non-empty relative path with forward slashes and no `.`/`..` segment: it cannot leave its root. */
    private static function isRelativePath(string $path): bool
    {
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            return false;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }
}
