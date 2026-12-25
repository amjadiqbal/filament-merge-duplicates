<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Actions;

use AmjadIqbal\FilamentMergeDuplicates\Concerns\ConfiguresMerge;
use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateFinder;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeAuthorizer;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeForm;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Record action: merge other records into this one. Suggested duplicates are pre-filled.
 *
 *     ->recordActions([MergeAction::make()])      // table row
 *     protected function getHeaderActions(): array { return [MergeAction::make()]; }   // edit/view page
 */
class MergeAction extends Action
{
    use ConfiguresMerge;

    /**
     * @var list<string>|null
     */
    protected ?array $searchColumns = null;

    public static function getDefaultName(): ?string
    {
        return 'mergeDuplicatesInto';
    }

    /**
     * Columns searched when picking other records. Default: the match rules' columns, else name/email.
     *
     * @param  list<string>  $columns
     */
    public function searchColumns(array $columns): static
    {
        $this->searchColumns = $columns;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('merge-duplicates::merge-duplicates.actions.merge_into'));
        $this->icon(Heroicon::OutlinedArrowsPointingIn);
        $this->color('gray');
        $this->modalWidth(Width::SevenExtraLarge);
        $this->modalIcon(Heroicon::OutlinedArrowsPointingIn);
        $this->modalHeading(fn (Model $record): string => __('merge-duplicates::merge-duplicates.modal.heading_into', [
            'title' => $this->definition($record)->getTitle($record),
        ]));
        $this->modalDescription(__('merge-duplicates::merge-duplicates.modal.description'));
        $this->modalSubmitActionLabel(__('merge-duplicates::merge-duplicates.modal.submit'));

        $this->visible(fn (Model $record): bool => MergeAuthorizer::canMerge(auth()->user(), $record, []));

        $this->fillForm(function (Model $record): array {
            $others = $this->suggested($record);

            return [
                'others' => $others->map(fn (Model $other): string => MergeForm::key($other))->all(),
                MergeForm::FIELD => $others->isEmpty()
                    ? null
                    : MergeForm::defaults($this->definition($record), $others->prepend($record)->values(), $record),
            ];
        });

        $this->schema(fn (Model $record): array => [
            Select::make('others')
                ->label(__('merge-duplicates::merge-duplicates.modal.others'))
                ->helperText(__('merge-duplicates::merge-duplicates.modal.others_helper'))
                ->multiple()
                ->searchable()
                ->live()
                ->maxItems(max(1, (int) config('merge-duplicates.max_records_per_merge', 10) - 1))
                ->options(fn (Get $get): array => $this->optionsFor($record, $this->recordsFromKeys($record, (array) $get('others'))))
                ->getSearchResultsUsing(fn (string $search): array => $this->optionsFor($record, $this->search($record, $search)))
                ->afterStateUpdated(function (Set $set, ?array $state) use ($record): void {
                    $others = $this->recordsFromKeys($record, (array) $state);

                    $set(MergeForm::FIELD, $others->isEmpty()
                        ? null
                        : MergeForm::defaults($this->definition($record), $others->prepend($record)->values(), $record));
                }),

            MergeForm::field($this->definition($record), collect([$record]), $record)
                ->viewData(fn (Get $get): array => ['grid' => MergeForm::grid(
                    $this->definition($record),
                    $this->recordsFromKeys($record, (array) $get('others'))->prepend($record)->values(),
                    $record,
                )])
                ->visible(fn (Get $get): bool => filled($get('others'))),
        ]);

        $this->action(function (Model $record, array $data, mixed $livewire): void {
            $others = $this->recordsFromKeys($record, (array) ($data['others'] ?? []));

            $log = $this->runMerge($this->definition($record), $others->prepend($record)->values(), $data);
            $this->success();

            if ($livewire instanceof EditRecord || $livewire instanceof ViewRecord) {
                $this->refreshRecordPage($livewire, $record, $log);
            }
        });

        $this->successNotification(null);
    }

    protected function definition(Model $record): MergeDefinition
    {
        return $this->getMergeDefinition($record::class);
    }

    /**
     * @return Collection<int, Model>
     */
    protected function suggested(Model $record): Collection
    {
        $definition = $this->definition($record);

        if ($definition->getRules() === []) {
            return collect();
        }

        try {
            $keys = DuplicateFinder::for($definition)->duplicatesOf($record)
                ->take(max(1, (int) config('merge-duplicates.max_records_per_merge', 10) - 1));
        } catch (Throwable) {
            return collect();
        }

        return $this->recordsFromKeys($record, $keys->all());
    }

    /**
     * @param  array<int, mixed>  $keys
     * @return Collection<int, Model>
     */
    protected function recordsFromKeys(Model $record, array $keys): Collection
    {
        $keys = array_values(array_filter($keys, fn (mixed $key): bool => filled($key) && (string) $key !== MergeForm::key($record)));

        if ($keys === []) {
            return collect();
        }

        return $this->definition($record)->newQuery()
            ->whereKey($keys)
            ->get()
            ->sortBy(fn (Model $other): int|false => array_search(MergeForm::key($other), array_map('strval', $keys), true))
            ->values();
    }

    /**
     * @return Collection<int, Model>
     */
    protected function search(Model $record, string $search): Collection
    {
        $definition = $this->definition($record);
        $columns = $this->searchColumns ?? $this->defaultSearchColumns($definition, $record);

        if ($columns === [] || trim($search) === '') {
            return collect();
        }

        return $definition->newQuery()
            ->whereKeyNot($record->getKey())
            ->where(function (Builder $query) use ($columns, $search, $record): void {
                foreach ($columns as $column) {
                    $query->orWhere($record->qualifyColumn($column), 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%');
                }
            })
            ->limit(50)
            ->get();
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return array<string, string>
     */
    protected function optionsFor(Model $record, Collection $records): array
    {
        $definition = $this->definition($record);

        return $records
            ->mapWithKeys(fn (Model $other): array => [MergeForm::key($other) => $definition->getTitle($other).' (#'.$other->getKey().')'])
            ->all();
    }

    /**
     * @return list<string>
     */
    protected function defaultSearchColumns(MergeDefinition $definition, Model $record): array
    {
        $columns = collect($definition->getRules())
            ->flatMap(fn (MatchRule $rule): array => $rule->columns)
            ->unique()
            ->values()
            ->all();

        if ($columns !== []) {
            return $columns;
        }

        return array_values(array_intersect(['name', 'title', 'email'], $definition->getAttributes()));
    }

    /**
     * On a record's edit or view page, the open form still holds the values from
     * before the merge: saving it would quietly undo the merge. Reload the
     * merged values, or go to the kept record when another one was kept.
     */
    protected function refreshRecordPage(EditRecord|ViewRecord $page, Model $record, MergeLog $log): void
    {
        if ((string) $log->survivor_id === (string) $record->getKey()) {
            $page->getRecord()->refresh();
            $page->refreshFormData(array_keys($log->survivor_changes ?? []));

            return;
        }

        $resource = $page::getResource();
        $page->redirect($resource::hasPage('edit')
            ? $resource::getUrl('edit', ['record' => $log->survivor_id])
            : $resource::getUrl('index'));
    }
}
