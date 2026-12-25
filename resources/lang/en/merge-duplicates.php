<?php

declare(strict_types=1);

return [
    'rules' => [
        'exact' => 'Same :columns',
        'fuzzy' => 'Similar :columns',
    ],

    'actions' => [
        'merge' => 'Merge',
        'merge_into' => 'Merge duplicates into this',
        'merge_selected' => 'Merge selected',
        'find_duplicates' => 'Find duplicates',
        'review' => 'Review',
        'undo' => 'Undo merge',
        'details' => 'Details',
        'rescan' => 'Scan again',
    ],

    'modal' => [
        'heading' => 'Merge :count records',
        'heading_into' => 'Merge into :title',
        'description' => 'Pick the record to keep, then the value to keep for each field that differs. Related records move to the kept record. You can undo this from the merge log.',
        'submit' => 'Merge records',
        'others' => 'Records to merge into this one',
        'others_helper' => 'Suggested duplicates are filled in. Search to add others.',
        'survivor' => 'Keep',
        'field' => 'Field',
        'kept' => 'Kept',
        'merged_away' => 'Merged away',
        'identical_hidden' => '{1} 1 field has the same value in every record.|[2,*] :count fields have the same value in every record.',
        'no_differences' => 'Every field has the same value. Merging keeps one record and moves the related records to it.',
        'related' => 'Related records that move',
        'related_none' => 'No related records to move.',
        'related_from' => ':count from :title',
        'empty' => 'empty',
        'created' => 'created :date',
        'pick_more' => 'Pick at least one more record to merge.',
    ],

    'notifications' => [
        'merged' => 'Records merged',
        'merged_body' => ':count records merged into :title.',
        'undone' => 'Merge undone',
        'undone_body' => 'The merged records are back, with their related records.',
        'failed' => 'Merge failed',
        'undo_failed' => 'Could not undo the merge',
        'view_log' => 'View merge log',
    ],

    'errors' => [
        'needs_two' => 'Pick at least two records to merge.',
        'too_many' => 'One merge can combine at most :max records.',
        'mixed_models' => 'Only records of the same kind can be merged.',
        'survivor_is_loser' => 'The kept record cannot also be merged away.',
        'unknown_source' => 'The value for :attribute must come from one of the merged records.',
        'records_changed' => 'One of the records was deleted or merged by someone else. Reload and try again.',
        'cancelled' => 'The merge was stopped.',
        'unauthorized' => 'You are not allowed to merge these records.',
        'already_undone' => 'This merge was already undone.',
        'newer_merge' => 'A later merge changed this record. Undo that one first.',
        'database' => 'The database refused the merge, often because a unique value would appear twice. Nothing was changed.',
        'survivor_missing' => 'The kept record no longer exists, so this merge cannot be undone.',
    ],

    'page' => [
        'title' => 'Duplicate :label',
        'navigation' => 'Duplicates',
        'columns' => [
            'records' => 'Records',
            'reason' => 'Why',
            'count' => 'Count',
            'score' => 'Similarity',
        ],
        'empty_heading' => 'No duplicates found',
        'empty_description' => 'No two records match the duplicate rules.',
        'truncated' => 'This scan stopped early on a large table, so some duplicates may be missing.',
        'no_rules' => 'No duplicate rules are set for this resource. Add MatchRule entries to see duplicates here.',
    ],

    'log' => [
        'navigation' => 'Merge log',
        'label' => 'merge',
        'plural' => 'merge log',
        'columns' => [
            'merged_at' => 'Merged',
            'type' => 'Type',
            'kept' => 'Kept record',
            'merged' => 'Merged away',
            'moved' => 'Related moved',
            'by' => 'By',
            'status' => 'Status',
        ],
        'status' => [
            'merged' => 'Merged',
            'undone' => 'Undone',
        ],
        'details' => [
            'changes' => 'Values copied to the kept record',
            'no_changes' => 'No values changed; the kept record kept its own.',
            'from' => 'Before',
            'to' => 'After',
            'moves' => 'Related records moved',
            'removed' => 'Merged-away records',
            'close' => 'Close',
        ],
        'undo_confirm' => 'The merged-away records come back as they were, with their related records. Values someone changed on the kept record since the merge stay as they are.',
    ],
];
