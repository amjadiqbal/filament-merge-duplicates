# Merge Duplicates for Filament

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/amjadiqbal/filament-merge-duplicates/main/art/banner-dark.png">
  <img alt="Merge Duplicates for Filament: two duplicate customer records printed on one sheet, off register, and the merged record below" src="https://raw.githubusercontent.com/amjadiqbal/filament-merge-duplicates/main/art/banner-light.png">
</picture>

Find duplicate records in your Filament panel and merge them safely. Compare the records side by side, pick the record
to keep and the value to keep for each field, and every related record moves over in one database transaction. Each
merge is written to a merge log, so you can undo it. It works with Filament 4 and 5.

[![Latest Version](https://img.shields.io/packagist/v/amjadiqbal/filament-merge-duplicates.svg?style=flat-square)](https://packagist.org/packages/amjadiqbal/filament-merge-duplicates)
[![PHP Version](https://img.shields.io/packagist/php-v/amjadiqbal/filament-merge-duplicates?style=flat-square)](https://packagist.org/packages/amjadiqbal/filament-merge-duplicates)
[![License](https://img.shields.io/packagist/l/amjadiqbal/filament-merge-duplicates.svg?style=flat-square)](LICENSE.md)

## What it does

- **Finds duplicates** by rules you set: exact matches on one or more columns (with email, phone, text and name
  normalizing), and fuzzy matches on names (Jaro-Winkler similarity with a threshold you choose).
- **Lists every duplicate group** on a "Find duplicates" page in your resource, with why they matched.
- **Compares records side by side**: one column per record, one row per field that differs. Click a cell to keep that
  value. The record with the most filled-in fields is suggested as the one to keep, and blank fields are filled from the
  others.
- **Moves related records**: HasMany, HasOne, MorphMany, MorphOne, BelongsToMany and MorphToMany, soft-deleted rows
  included. When both records link to the same row of a many-to-many relation, the kept record's link and pivot data stay.
- **Runs in one transaction**: it locks and re-reads the records first, so a stale screen never overwrites newer data,
  and any failure rolls everything back.
- **Keeps a merge log with undo**: removed records come back exactly as they were, related rows move back, and the
  kept record gets its old values back (except values someone changed after the merge).
- **Respects your policies**: merging needs `update` on the kept record and `delete` on each removed one.

## Requirements

| | |
|---|---|
| PHP | 8.3 to 8.5 (current Filament releases need 8.3) |
| Laravel | 12 or 13 |
| Filament | 4 or 5 |
| Database | SQLite, MySQL / MariaDB, PostgreSQL |

## Installation

```bash
composer require amjadiqbal/filament-merge-duplicates
```

Publish and run the migration (it creates the `merge_logs` table):

```bash
php artisan vendor:publish --tag="merge-duplicates-migrations"
php artisan migrate
```

Add the plugin to your panel. It registers the **Merge log** page, where merges can be undone:

```php
use AmjadIqbal\FilamentMergeDuplicates\MergeDuplicatesPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(
            MergeDuplicatesPlugin::make()
                ->navigationGroup('Settings'), // optional
        );
}
```

## Set the duplicate rules

Put the rules on the model, so every action and page uses the same ones:

```php
use AmjadIqbal\FilamentMergeDuplicates\Contracts\DefinesMerging;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;

class Customer extends Model implements DefinesMerging
{
    public static function mergeDefinition(MergeDefinition $definition): MergeDefinition
    {
        return $definition
            ->match([
                MatchRule::exact('email')->normalize('email'),
                MatchRule::exact('phone')->normalize('digits'),
                MatchRule::exact(['first_name', 'last_name', 'company_id']),
                MatchRule::fuzzy('name', threshold: 0.92),
            ])
            ->exceptAttributes(['api_token'])     // never offered in the compare grid
            ->exceptRelations(['auditLogs']);     // never moved
    }
}
```

Rules are OR-ed: two records are duplicates when any rule matches, and records chain into one group (A matches B on
email, B matches C on phone). The columns inside one rule must all match. A blank value never matches.

Normalizers: `default` / `text` (lower case, accents and punctuation removed), `name` (like text, words sorted, so
"Smith, John" equals "John Smith"), `email`, `digits` / `phone`, `alphanumeric`, `raw`, a closure, or your own:

```php
Normalizer::extend('domain', fn ($value) => parse_url($value, PHP_URL_HOST));
```

## Add the actions

```php
use AmjadIqbal\FilamentMergeDuplicates\Actions\MergeAction;
use AmjadIqbal\FilamentMergeDuplicates\Actions\MergeBulkAction;

public static function table(Table $table): Table
{
    return $table
        ->recordActions([
            MergeAction::make(),       // "Merge duplicates into this": suggested duplicates are filled in
        ])
        ->toolbarActions([
            MergeBulkAction::make(),   // "Merge selected": merge the ticked rows
        ]);
}
```

`MergeAction` also works as a header action on an edit or view page.

Every action accepts the same settings as the model, if you prefer to set them there:
`->match([...])`, `->mergeAttributes([...])`, `->exceptAttributes([...])`, `->mergeRelations([...])`,
`->exceptRelations([...])` and `->modifyDefinitionUsing(fn (MergeDefinition $definition) => ...)`.

## Add the "Find duplicates" page

```php
use AmjadIqbal\FilamentMergeDuplicates\Pages\FindDuplicates;

class CustomerDuplicates extends FindDuplicates
{
    protected static string $resource = CustomerResource::class;
}
```

```php
// CustomerResource
public static function getPages(): array
{
    return [
        'index' => Pages\ListCustomers::route('/'),
        'duplicates' => CustomerDuplicates::route('/duplicates'),
        // ...
    ];
}
```

Link to it from the list page, for example
`Action::make('duplicates')->url(CustomerResource::getUrl('duplicates'))`.
To scan only part of the table (one tenant, active records), use
`$definition->modifyQueryUsing(fn (Builder $query) => $query->where('team_id', auth()->user()->team_id))`.

Scans are cached for 5 minutes (`scan.cache_seconds`); "Scan again" and every merge clear the cache. Large tables are
read in chunks up to `scan.max_records` (100,000), and fuzzy rules stop after `scan.max_fuzzy_comparisons`; the page
says so when a scan stopped early.

## How a merge works

1. Every record is locked and read again.
2. Each removed record's related rows are re-pointed at the kept record. For a HasOne, the kept record's own row wins.
3. Removed records are deleted: soft deleted when the model uses `SoftDeletes`, otherwise deleted
   (set `losers` to `force_delete` to always remove the row).
4. The chosen values are copied to the kept record, which is saved, so its model events and observers run.
5. A merge log entry stores the kept record's old values, every removed record in full and every moved row.

Related rows are moved with plain queries, so their model events do not fire. Listen to `RecordsMerged` if you need to
react. Throw from a `RecordsMerging` listener to stop a merge.

A unique index can refuse a value (for example when you keep a removed record's email on a soft-deleted table). The merge
then rolls back and says so.

## Undo

Open **Merge log**, find the merge and choose **Undo merge**. A merge can be undone while no later merge changed the same
kept record (undo the later one first). Merge logs hold personal data; set `log.prune_after_days` and schedule
`php artisan model:prune` to delete old ones (a pruned merge can no longer be undone).

## Authorization

| Ability | Checked on | When |
|---|---|---|
| `update` | the kept record | every merge |
| `delete` | each removed record | every merge |
| `merge` | the kept record | if your policy has a `merge()` method |
| `mergeAny` | the model | if your policy has it: shows the page and bulk action |
| `undoMerge` | the kept record | if your policy has it (else `update`) |

A model without a policy can be merged by any signed-in user, as Filament itself allows; set
`authorize_without_policy` to `false` to require one. The merge log is visible to signed-in users unless you register a
policy for `MergeLog` or pass `->authorizeLogUsing(fn () => auth()->user()->isAdmin())` to the plugin.

## Configuration

```bash
php artisan vendor:publish --tag="merge-duplicates-config"
```

| Key | Default | |
|---|---|---|
| `losers` | `delete` | `delete` (soft when possible) or `force_delete` |
| `max_records_per_merge` | `10` | records one merge may combine |
| `authorize_without_policy` | `true` | allow merging models that have no policy |
| `scan.max_records` | `100000` | rows one scan reads |
| `scan.max_fuzzy_comparisons` | `2000000` | fuzzy comparisons before a scan stops |
| `scan.cache_seconds` | `300` | cache for the duplicates page |
| `log.prune_after_days` | `null` | prune merge logs older than this |
| `merge_log_resource.enabled` | `true` | show the Merge log page |

Translations: `php artisan vendor:publish --tag="merge-duplicates-translations"`.

## Using it without Filament screens

```php
use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateFinder;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergePlan;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeUndoer;
use AmjadIqbal\FilamentMergeDuplicates\Merging\RecordMerger;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;

$definition = MergeDefinition::for(Customer::class);

$groups = DuplicateFinder::for($definition)->groups();   // Collection of DuplicateGroup (keys, reasons, score)

$plan = MergePlan::make($definition, $keep, [$duplicate], ['phone' => $duplicate->getKey()]);
$log = RecordMerger::make()->merge($plan, auth()->user());

MergeUndoer::make()->undo($log, auth()->user());
```

## Testing

```bash
composer test
```

## Support

- 🐛 **Bug or feature request**: [open an issue](https://github.com/amjadiqbal/filament-merge-duplicates/issues)
- 🔒 **Security issue**: please report it privately through GitHub's security tab

## Need this customised, or something built?

I'm available for custom development, package integration, and technical consulting.

[![Hire me on Upwork](https://img.shields.io/badge/Hire%20me-Upwork-6FDA44?style=flat-square&logo=upwork&logoColor=white)](https://www.upwork.com/freelancers/amjadkhatri)

## More packages

This is part of a family of open-source packages. See [all of them](https://github.com/amjadiqbal?tab=repositories).

| | |
|---|---|
| [filament-deleted-records](https://github.com/amjadiqbal/filament-deleted-records) | A recycle bin for Filament: browse, restore or delete records |
| [filament-change-requests](https://github.com/amjadiqbal/filament-change-requests) | Hold record edits in Filament for approval, with a field-by-field diff |

## Credits

- [Amjad Iqbal](https://github.com/amjadiqbal)

## License

The MIT License (MIT). See [LICENSE.md](LICENSE.md).
