<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Events;

use AmjadIqbal\FilamentMergeDuplicates\Merging\MergePlan;

/**
 * Fired inside the transaction, before anything changes. Throw from a listener to stop the merge.
 */
final class RecordsMerging
{
    public function __construct(public readonly MergePlan $plan) {}
}
