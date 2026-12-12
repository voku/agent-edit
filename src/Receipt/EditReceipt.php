<?php

declare(strict_types=1);

namespace voku\AgentEdit\Receipt;

use RuntimeException;
use voku\AgentEdit\EditEngine;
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
     * Reads the receipt a bundle holds. Fails closed on a missing or unreadable receipt, an unsupported
     * schema_version or fields of the wrong type.
     */
    public static function fromBundle(string $bundleDirectory): self
    {
        $path = rtrim($bundleDirectory, '/') . '/' . EditEngine::RECEIPT_FILE;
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
        $plan = is_array($receipt['plan'] ?? null) ? $receipt['plan'] : [];
        $runner = is_array($receipt['runner'] ?? null) ? $receipt['runner'] : [];
        $mapRoot = $receipt['map_root'] ?? '';
        $source = $receipt['changed_files_source'] ?? '';
        if (!is_string($receipt['status'] ?? null) || !is_string($mapRoot) || !is_string($source)) {
            throw new RuntimeException('Malformed agent-edit receipt: ' . $path);
        }

        return new self(
            status: $receipt['status'],
            exitCode: is_int($runner['exit_code'] ?? null) ? $runner['exit_code'] : null,
            bundleDirectory: $bundleDirectory,
            receiptPath: $path,
            planType: is_string($plan['type'] ?? null) ? $plan['type'] : '',
            targetId: is_string($plan['target_id'] ?? null) ? $plan['target_id'] : '',
            plannedChanges: self::plannedChanges($receipt['planned_changes'] ?? [], $path),
            changedFiles: self::stringList($receipt['changed_files'] ?? [], $path),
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

    /** @return list<string> */
    private static function stringList(mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException('Malformed agent-edit receipt: ' . $path);
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new RuntimeException('Malformed agent-edit receipt: ' . $path);
            }
        }

        /** @var list<string> $value */
        return $value;
    }

    /** @return list<array{path: string, change: string, final_path?: string, lines_added: int, lines_removed: int}> */
    private static function plannedChanges(mixed $value, string $path): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException('Malformed agent-edit receipt: ' . $path);
        }
        $changes = [];
        foreach ($value as $change) {
            if (!is_array($change) || !is_string($change['path'] ?? null) || (isset($change['final_path']) && !is_string($change['final_path']))) {
                throw new RuntimeException('Malformed agent-edit receipt: ' . $path);
            }
            $entry = [
                'path' => $change['path'],
                'change' => is_string($change['change'] ?? null) ? $change['change'] : '',
                'lines_added' => is_int($change['lines_added'] ?? null) ? $change['lines_added'] : 0,
                'lines_removed' => is_int($change['lines_removed'] ?? null) ? $change['lines_removed'] : 0,
            ];
            if (isset($change['final_path'])) {
                $entry['final_path'] = $change['final_path'];
            }
            $changes[] = $entry;
        }

        return $changes;
    }
}
