<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Pages;

use AmjadIqbal\FilamentMergeDuplicates\Concerns\ConfiguresMerge;
use AmjadIqbal\FilamentMergeDuplicates\FilamentMergeDuplicatesServiceProvider;
use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateFinder;
use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateGroup;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeAuthorizer;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeForm;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * A resource page listing every group of duplicates, each with a "Review" action that opens the merge form.
 *
 *     class CustomerDuplicates extends FindDuplicates
 *     {
 *         protected static string $resource = CustomerResource::class;
 *
 *         protected function matchRules(): array
 *         {
 *             return [MatchRule::exact('email')->normalize('email'), MatchRule::fuzzy('name', 0.92)];
 *         }
 *     }
 *
 *     // CustomerResource::getPages(): 'duplicates' => CustomerDuplicates::route('/duplicates'),
 */
abstract class FindDuplicates extends Page implements HasTable
{
    use ConfiguresMerge;
    use InteractsWithTable;

    protected string $view = 'merge-duplicates::pages.find-duplicates';

    public bool $scanWasTruncated = false;

    /**
     * @var Collection<int, DuplicateGroup>|null
     */
    protected ?Collection $groups = null;

    /**
     * @var list<\Closure(Table, FindDuplicates): mixed>
     */
    protected static array $tableConfigurators = [];

    /**
     * Change every duplicates page's table, e.g. to add header or bulk actions (used by Pro).
     *
     * @param  \Closure(Table, FindDuplicates): mixed  $callback
     */
    public static function configureTableUsing(\Closure $callback): void
    {
        static::$tableConfigurators[] = $callback;
    }

    public static function flushTableConfigurators(): void
    {
        static::$tableConfigurators = [];
    }

    /**
     * The duplicate group for a table row.
     *
     * @param  array<string, mixed>  $row
     * @return Collection<int, Model>
     */
    public function recordsForRow(array $row): Collection
    {
        return $this->groupRecords($row);
    }

    /**
     * Rules for this page. Empty means: use the model's DefinesMerging rules.
     *
     * @return list<MatchRule>
     */
    protected function matchRules(): array
    {
        return [];
    }

    protected function configureDefinition(MergeDefinition $definition): MergeDefinition
    {
        return $definition;
    }

    public static function canAccess(array $parameters = []): bool
    {
        return parent::canAccess($parameters)
            && MergeAuthorizer::canMergeAny(auth()->user(), static::getResource()::getModel());
    }

    public function getTitle(): string
    {
        return __('merge-duplicates::merge-duplicates.page.title', [
            'label' => static::getResource()::getTitleCasePluralModelLabel(),
        ]);
    }

    public static function getNavigationLabel(): string
    {
        return __('merge-duplicates::merge-duplicates.page.navigation');
    }

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return Heroicon::OutlinedSquare2Stack;
    }

    public function definition(): MergeDefinition
    {
        if ($this->matchRules() !== []) {
            $this->match($this->matchRules());
        }

        return $this->configureDefinition($this->getMergeDefinition(static::getResource()::getModel()));
    }

    public function hasRules(): bool
    {
        return $this->definition()->getRules() !== [];
    }

    /**
     * @return Collection<int, DuplicateGroup>
     */
    public function groups(): Collection
    {
        if ($this->groups !== null) {
            return $this->groups;
        }

        $definition = $this->definition();

        if ($definition->getRules() === []) {
            return $this->groups = collect();
        }

        $scan = function () use ($definition): array {
            $finder = DuplicateFinder::for($definition);
            $groups = $finder->groups();

            return [
                'groups' => $groups->map(fn (DuplicateGroup $group): array => $group->toArray())->values()->all(),
                'truncated' => $finder->wasTruncated(),
            ];
        };

        $seconds = (int) config('merge-duplicates.scan.cache_seconds', 300);
        $result = $seconds > 0 ? Cache::remember($this->cacheKey(), $seconds, $scan) : $scan();

        $this->scanWasTruncated = (bool) $result['truncated'];

        return $this->groups = collect($result['groups'])
            ->filter(fn (mixed $group): bool => is_array($group))
            ->map(fn (array $group): DuplicateGroup => DuplicateGroup::fromArray($group))
            ->values();
    }

    public function forgetScan(): void
    {
        Cache::forget($this->cacheKey());
        $this->groups = null;
        $this->resetTable();
    }

    protected function cacheKey(): string
    {
        $query = $this->definition()->newQuery();

        $version = (int) Cache::get(FilamentMergeDuplicatesServiceProvider::scanVersionKey($query->getModel()::class), 0);

        return 'merge-duplicates:scan:v2:'.md5(static::class.'|'.$version.'|'.$query->toRawSql().'|'.serialize(array_map(
            fn (MatchRule $rule): array => [$rule->type, $rule->columns, $rule->threshold, $rule->getLabel()],
            $this->definition()->getRules(),
        )));
    }

    public function table(Table $table): Table
    {
        $table = $this->baseTable($table);

        foreach (static::$tableConfigurators as $configure) {
            $configure($table, $this);
        }

        return $table;
    }

    protected function baseTable(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $groups = $this->groups();
                $perPage = $recordsPerPage === 'all' ? max(1, $groups->count()) : (int) $recordsPerPage;
                $page = max(1, (int) $page);

                $slice = $groups->forPage($page, $perPage)->values();
                $models = $this->definition()->newQuery()
                    ->whereKey($slice->flatMap(fn (DuplicateGroup $group): array => $group->keys)->all())
                    ->get()
                    ->keyBy(fn (Model $record): string => MergeForm::key($record));

                $rows = $slice->mapWithKeys(fn (DuplicateGroup $group): array => [$group->id() => [
                    'id' => $group->id(),
                    'keys' => array_map('strval', $group->keys),
                    'titles' => collect($group->keys)
                        ->map(fn (int|string $key): ?Model => $models->get((string) $key))
                        ->filter()
                        ->map(fn (Model $record): string => $this->definition()->getTitle($record).' (#'.$record->getKey().')')
                        ->implode("\n"),
                    'reason' => implode(', ', $group->reasons),
                    'count' => $group->count(),
                    'score' => $group->score,
                ]])->all();

                return new LengthAwarePaginator($rows, $groups->count(), $perPage, $page);
            })
            ->columns([
                TextColumn::make('titles')
                    ->label(__('merge-duplicates::merge-duplicates.page.columns.records'))
                    ->listWithLineBreaks()
                    ->separator("\n")
                    ->weight('medium'),
                TextColumn::make('reason')
                    ->label(__('merge-duplicates::merge-duplicates.page.columns.reason'))
                    ->badge()
                    ->color('gray')
                    ->separator(', '),
                TextColumn::make('count')
                    ->label(__('merge-duplicates::merge-duplicates.page.columns.count'))
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('score')
                    ->label(__('merge-duplicates::merge-duplicates.page.columns.score'))
                    ->formatStateUsing(fn (float|int|string $state): string => ((float) $state) >= 1 ? '100%' : round(((float) $state) * 100).'%')
                    ->alignEnd(),
            ])
            ->recordActions([
                $this->reviewAction(),
            ])
            ->headerActions([
                Action::make('rescan')
                    ->label(__('merge-duplicates::merge-duplicates.actions.rescan'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->action(fn () => $this->forgetScan()),
            ])
            ->emptyStateHeading(fn (): string => $this->hasRules()
                ? __('merge-duplicates::merge-duplicates.page.empty_heading')
                : __('merge-duplicates::merge-duplicates.page.no_rules'))
            ->emptyStateDescription(fn (): ?string => $this->hasRules()
                ? __('merge-duplicates::merge-duplicates.page.empty_description')
                : null)
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle);
    }

    protected function reviewAction(): Action
    {
        return Action::make('review')
            ->label(__('merge-duplicates::merge-duplicates.actions.review'))
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->button()
            ->color('primary')
            ->modalWidth(Width::SevenExtraLarge)
            ->modalHeading(fn (array $record): string => __('merge-duplicates::merge-duplicates.modal.heading', ['count' => $record['count']]))
            ->modalDescription(__('merge-duplicates::merge-duplicates.modal.description'))
            ->modalSubmitActionLabel(__('merge-duplicates::merge-duplicates.modal.submit'))
            ->fillForm(fn (array $record): array => [
                MergeForm::FIELD => MergeForm::defaults($this->definition(), $this->groupRecords($record)),
            ])
            ->schema(fn (array $record): array => [
                MergeForm::field($this->definition(), $this->groupRecords($record)),
            ])
            ->action(function (array $record, array $data): void {
                $records = $this->groupRecords($record);

                if ($records->count() < 2) {
                    $this->forgetScan();

                    return;
                }

                $this->runMerge($this->definition(), $records, $data);
                $this->forgetScan();
            });
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Collection<int, Model>
     */
    protected function groupRecords(array $row): Collection
    {
        return $this->definition()->newQuery()->whereKey($row['keys'] ?? [])->get()->values();
    }
}
