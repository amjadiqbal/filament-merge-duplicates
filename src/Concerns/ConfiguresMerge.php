<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Concerns;

use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeAuthorizer;
use AmjadIqbal\FilamentMergeDuplicates\Merging\RecordMerger;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeForm;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Lets an action carry its own merge setup, on top of the model's DefinesMerging (if any).
 */
trait ConfiguresMerge
{
    /**
     * @var list<MatchRule>|null
     */
    protected ?array $matchRules = null;

    /**
     * @var list<string>|null
     */
    protected ?array $mergeAttributes = null;

    /**
     * @var list<string>|null
     */
    protected ?array $mergeRelations = null;

    /**
     * @var list<string>
     */
    protected array $exceptMergeAttributes = [];

    /**
     * @var list<string>
     */
    protected array $exceptMergeRelations = [];

    protected ?Closure $modifyDefinitionUsing = null;

    /**
     * @param  list<MatchRule>  $rules
     */
    public function match(array $rules): static
    {
        $this->matchRules = $rules;

        return $this;
    }

    /**
     * @param  list<string>  $attributes
     */
    public function mergeAttributes(array $attributes): static
    {
        $this->mergeAttributes = $attributes;

        return $this;
    }

    /**
     * @param  list<string>  $attributes
     */
    public function exceptAttributes(array $attributes): static
    {
        $this->exceptMergeAttributes = $attributes;

        return $this;
    }

    /**
     * @param  list<string>  $relations
     */
    public function mergeRelations(array $relations): static
    {
        $this->mergeRelations = $relations;

        return $this;
    }

    /**
     * @param  list<string>  $relations
     */
    public function exceptRelations(array $relations): static
    {
        $this->exceptMergeRelations = $relations;

        return $this;
    }

    /**
     * @param  Closure(MergeDefinition): MergeDefinition  $callback
     */
    public function modifyDefinitionUsing(Closure $callback): static
    {
        $this->modifyDefinitionUsing = $callback;

        return $this;
    }

    /**
     * @param  class-string<Model>  $model
     */
    public function getMergeDefinition(string $model): MergeDefinition
    {
        $definition = MergeDefinition::for($model);

        if ($this->matchRules !== null) {
            $definition->match($this->matchRules);
        }

        if ($this->mergeAttributes !== null) {
            $definition->attributes($this->mergeAttributes);
        }

        if ($this->mergeRelations !== null) {
            $definition->relations($this->mergeRelations);
        }

        if ($this->exceptMergeAttributes !== []) {
            $definition->exceptAttributes($this->exceptMergeAttributes);
        }

        if ($this->exceptMergeRelations !== []) {
            $definition->exceptRelations($this->exceptMergeRelations);
        }

        if (! $definition->hasTitleCallback()) {
            $definition->titleUsing(function (Model $record) use ($definition): string {
                $title = method_exists($this, 'getCustomRecordTitle') ? $this->getCustomRecordTitle($record) : null;

                if (blank($title) && ($resource = Filament::getModelResource($record)) && filled($resource::getRecordTitleAttribute())) {
                    $title = $resource::getRecordTitle($record);
                }

                return filled($title) ? (string) $title : $definition->defaultTitle($record);
            });
        }

        if ($this->modifyDefinitionUsing !== null) {
            $definition = ($this->modifyDefinitionUsing)($definition) ?? $definition;
        }

        return $definition;
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  array<string, mixed>  $data
     */
    protected function runMerge(MergeDefinition $definition, Collection $records, array $data): MergeLog
    {
        try {
            $plan = MergeForm::plan($definition, $records, $data[MergeForm::FIELD] ?? null);
            $log = RecordMerger::make()->merge($plan, auth()->user());
        } catch (MergeException $exception) {
            Notification::make()
                ->danger()
                ->title(__('merge-duplicates::merge-duplicates.notifications.failed'))
                ->body($exception->getMessage())
                ->send();

            throw new Halt;
        } catch (QueryException $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title(__('merge-duplicates::merge-duplicates.notifications.failed'))
                ->body(__('merge-duplicates::merge-duplicates.errors.database'))
                ->send();

            throw new Halt;
        }

        $notification = Notification::make()
            ->success()
            ->title(__('merge-duplicates::merge-duplicates.notifications.merged'))
            ->body(__('merge-duplicates::merge-duplicates.notifications.merged_body', [
                'count' => $records->count(),
                'title' => $log->survivor_label,
            ]));

        if ($url = self::mergeLogUrl()) {
            $notification->actions([
                Action::make('view-log')
                    ->label(__('merge-duplicates::merge-duplicates.notifications.view_log'))
                    ->url($url)
                    ->link(),
            ]);
        }

        $notification->send();

        return $log;
    }

    /**
     * @param  class-string<Model>  $model
     */
    protected function userCanMergeAny(string $model): bool
    {
        return MergeAuthorizer::canMergeAny(auth()->user(), $model);
    }

    protected static function mergeLogUrl(): ?string
    {
        try {
            $panel = Filament::getCurrentPanel();

            if ($panel === null || ! in_array(MergeLogResource::class, $panel->getResources(), true)) {
                return null;
            }

            return MergeLogResource::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }
}
