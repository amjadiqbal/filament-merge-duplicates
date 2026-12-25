<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Events;

use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;

/**
 * Fired after an undo commits.
 */
final class MergeUndone
{
    public function __construct(public readonly MergeLog $log) {}
}
