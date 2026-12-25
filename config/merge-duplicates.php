<?php

declare(strict_types=1);

return [

    /*
    | Table for the merge log (what undo reads back).
    */
    'table' => 'merge_logs',

    /*
    | What happens to the records merged away:
    |  - 'delete': soft delete when the model uses SoftDeletes, otherwise delete;
    |  - 'force_delete': always remove the row (undo still brings it back from the log).
    */
    'losers' => 'delete',

    /*
    | Most records one merge may combine (the kept record included).
    */
    'max_records_per_merge' => 10,

    /*
    | When a model has no policy, may signed-in users merge it? Filament itself allows every action
    | on a resource without a policy; set false to require a policy for merging.
    */
    'authorize_without_policy' => true,

    'scan' => [
        // Most records one duplicate scan reads from the table.
        'max_records' => 100_000,

        // Most fuzzy pair comparisons one scan makes before it stops and says the result is partial.
        'max_fuzzy_comparisons' => 2_000_000,

        // Seconds to cache a resource's duplicate groups on the "Find duplicates" page (0 = no cache).
        'cache_seconds' => 300,
    ],

    'log' => [
        // Prune merge logs older than this many days with `php artisan model:prune`; null keeps them.
        // A pruned merge can no longer be undone.
        'prune_after_days' => null,
    ],

    'merge_log_resource' => [
        'enabled' => true,
        'navigation_group' => null,
        'navigation_sort' => null,
    ],
];
