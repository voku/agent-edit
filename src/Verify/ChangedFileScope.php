<?php

declare(strict_types=1);

namespace voku\AgentEdit\Verify;

use RuntimeException;

/**
 * Git observes `changed_files` relative to the repository root, while a Map plan names paths relative to its map
 * root. With a nested map root the receipt records that root as `map_root`, and verification compares in the plan's
 * frame. A change outside the map root is outside every Map plan's scope and fails closed.
 */
final class ChangedFileScope
{
    /** @param array<string, mixed> $execution the receipt */
    public static function mapRelative(array $execution, string $path): string
    {
        $mapRoot = $execution['map_root'] ?? '';
        if (!is_string($mapRoot)) {
            throw new RuntimeException('Refactor execution contains invalid map_root evidence.');
        }
        if ($mapRoot === '') {
            return $path;
        }
        $path = str_replace('\\', '/', $path);
        if (!str_starts_with($path, $mapRoot . '/')) {
            throw new RuntimeException('Observed changed file lies outside the map root ' . $mapRoot . ': ' . $path);
        }

        return substr($path, strlen($mapRoot) + 1);
    }
}
