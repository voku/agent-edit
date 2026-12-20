<?php

declare(strict_types=1);

namespace voku\AgentEdit\Verify;

use voku\AgentMap\Index\AgentMapIndex;

/** Keeps the complete Map evidence when a checkout is reached under another root. */
final class MapRootResolver
{
    public static function forRoot(AgentMapIndex $map, string $root): AgentMapIndex
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if (rtrim(str_replace('\\', '/', $map->root), '/') === $root) {
            return $map;
        }
        // @phpstan-ignore function.alreadyNarrowedType (supported older Map releases lack withRoot)
        if (method_exists($map, 'withRoot')) {
            return $map->withRoot($root);
        }

        // Older supported Agent Map versions have no withRoot(), but carry these evidence fields.
        return new AgentMapIndex(
            $map->schemaVersion,
            $root,
            $map->backend,
            $map->files,
            $map->relations,
            $map->diagnostics,
            $map->fingerprint,
            $map->localBindings,
            $map->localExits,
        );
    }
}
