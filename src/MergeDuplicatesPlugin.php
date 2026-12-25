<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates;

use AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Throwable;
use UnitEnum;

class MergeDuplicatesPlugin implements Plugin
{
    protected bool $mergeLog = true;

    protected string|UnitEnum|null $navigationGroup = null;

    protected ?int $navigationSort = null;

    protected ?Closure $authorizeLogUsing = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function current(): ?static
    {
        try {
            $plugin = Filament::getCurrentPanel()?->getPlugin('merge-duplicates');
        } catch (Throwable) {
            return null;
        }

        return $plugin instanceof static ? $plugin : null;
    }

    public function getId(): string
    {
        return 'merge-duplicates';
    }

    /**
     * Show the "Merge log" resource with undo (on by default).
     */
    public function mergeLog(bool $condition = true): static
    {
        $this->mergeLog = $condition;

        return $this;
    }

    public function navigationGroup(string|UnitEnum|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    /**
     * Who may open the merge log, when MergeLog has no policy. Default: any signed-in user.
     */
    public function authorizeLogUsing(?Closure $callback): static
    {
        $this->authorizeLogUsing = $callback;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->navigationGroup;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function getAuthorizeLogUsing(): ?Closure
    {
        return $this->authorizeLogUsing;
    }

    public function register(Panel $panel): void
    {
        if ($this->mergeLog && config('merge-duplicates.merge_log_resource.enabled', true)) {
            $panel->resources([MergeLogResource::class]);
        }
    }

    public function boot(Panel $panel): void {}
}
