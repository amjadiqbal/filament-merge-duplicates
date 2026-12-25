<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates;

use AmjadIqbal\FilamentMergeDuplicates\Events\MergeUndone;
use AmjadIqbal\FilamentMergeDuplicates\Events\RecordsMerged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentMergeDuplicatesServiceProvider extends PackageServiceProvider
{
    public static string $name = 'merge-duplicates';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasMigration('create_merge_logs_table');
    }

    public function packageBooted(): void
    {
        // Any merge or undo makes cached duplicate scans of that model stale.
        Event::listen(RecordsMerged::class, fn (RecordsMerged $event) => self::bumpScanVersion($event->log->model_type));
        Event::listen(MergeUndone::class, fn (MergeUndone $event) => self::bumpScanVersion($event->log->model_type));
    }

    public static function scanVersionKey(string $model): string
    {
        return 'merge-duplicates:version:'.md5($model);
    }

    private static function bumpScanVersion(string $model): void
    {
        Cache::forever(self::scanVersionKey($model), (int) Cache::get(self::scanVersionKey($model), 0) + 1);
    }
}
