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

        return $map->withRoot($root);
    }
}
