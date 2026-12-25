<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Events;

use AmjadIqbal\FilamentMergeDuplicates\Merging\MergePlan;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;

/**
 * Fired after the merge transaction commits.
 */
final class RecordsMerged
{
    public function __construct(
        public readonly MergePlan $plan,
        public readonly MergeLog $log,
    ) {}
}
