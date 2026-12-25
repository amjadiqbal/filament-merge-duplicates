<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Contracts;

use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;

/**
 * Optional: put a model's merge setup on the model, so every action and page shares it.
 */
interface DefinesMerging
{
    public static function mergeDefinition(MergeDefinition $definition): MergeDefinition;
}
