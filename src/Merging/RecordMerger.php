<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Merging;

use AmjadIqbal\FilamentMergeDuplicates\Events\RecordsMerged;
use AmjadIqbal\FilamentMergeDuplicates\Events\RecordsMerging;
use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Runs a MergePlan in one database transaction:
 *
 *  1. locks and re-reads every record, so a stale form never overwrites newer data;
 *  2. moves each removed record's related rows to the kept record;
 *  3. deletes the removed records (soft delete when the model supports it, unless configured);
 *  4. copies the chosen values onto the kept record and saves it (model events fire);
 *  5. writes a MergeLog that undo can replay backwards.
 *
 * Any failure rolls the whole merge back.
 */
final class RecordMerger
{
    public function __construct(private readonly RelationMover $mover = new RelationMover) {}

    public static function make(): self
    {
        return app(self::class);
    }

    public function merge(MergePlan $plan, ?Authenticatable $user = null, bool $authorize = true): MergeLog
    {
        $connection = $plan->survivor->getConnection();

        [$log, $freshPlan] = $connection->transaction(function () use ($plan, $user, $authorize): array {
            [$survivor, $losers] = $this->lockFresh($plan);

            $freshPlan = new MergePlan($plan->definition, $survivor, $losers, $plan->sources, $plan->relations);

            if ($authorize && ! MergeAuthorizer::canMerge($user, $survivor, $losers)) {
                throw MergeException::unauthorized();
            }

            event(new RecordsMerging($freshPlan));

            $before = $survivor->getAttributes();
            $loserSnapshots = [];

            foreach ($losers as $loser) {
                $loserSnapshots[(string) $loser->getKey()] = $loser->getAttributes();
            }

            $moves = [];

            foreach ($losers as $loser) {
                foreach ($freshPlan->relations as $relation) {
                    $move = $this->mover->move($survivor, $loser, $relation);

                    if ($move !== null) {
                        $moves[] = ['loser' => $loser->getKey(), ...$move];
                    }
                }
            }

            $strategy = $this->deleteLosers($freshPlan, $losers);

            $changes = $this->applyValues($freshPlan, $survivor, $before);

            $log = new MergeLog;
            $log->forceFill([
                'model_type' => $survivor::class,
                'survivor_id' => (string) $survivor->getKey(),
                'survivor_label' => mb_substr($plan->definition->getTitle($survivor), 0, 250),
                'loser_ids' => $losers->map(fn (Model $loser): int|string => $loser->getKey())->values()->all(),
                'survivor_before' => $before,
                'survivor_changes' => $changes,
                'losers' => $loserSnapshots,
                'relation_moves' => $moves,
                'loser_strategy' => $strategy,
                'merged_at' => now(),
            ]);

            if ($user instanceof Model) {
                $log->mergedBy()->associate($user);
            }

            $log->save();

            return [$log, $freshPlan];
        });

        event(new RecordsMerged($freshPlan, $log));

        return $log;
    }

    /**
     * @return array{0: Model, 1: Collection<int, Model>}
     */
    private function lockFresh(MergePlan $plan): array
    {
        $model = $plan->survivor;
        $keys = $plan->records()->map(fn (Model $record): int|string => $record->getKey())->all();

        $fresh = $model->newQueryWithoutScopes()
            ->whereKey($keys)
            ->lockForUpdate()
            ->get()
            ->keyBy(fn (Model $record): string => (string) $record->getKey());

        $survivor = $fresh->get((string) $model->getKey());

        if ($survivor === null || $fresh->count() !== count($keys)) {
            throw new MergeException(__('merge-duplicates::merge-duplicates.errors.records_changed'));
        }

        if ($this->isTrashed($survivor)) {
            throw new MergeException(__('merge-duplicates::merge-duplicates.errors.records_changed'));
        }

        $losers = $plan->losers
            ->map(fn (Model $loser): Model => $fresh->get((string) $loser->getKey()))
            ->values();

        foreach ($losers as $loser) {
            if ($this->isTrashed($loser)) {
                throw new MergeException(__('merge-duplicates::merge-duplicates.errors.records_changed'));
            }
        }

        return [$survivor, $losers];
    }

    /**
     * @param  Collection<int, Model>  $losers
     */
    private function deleteLosers(MergePlan $plan, Collection $losers): string
    {
        $soft = $plan->definition->usesSoftDeletes()
            && config('merge-duplicates.losers', 'delete') !== 'force_delete';

        foreach ($losers as $loser) {
            if ($soft) {
                $loser->delete();

                continue;
            }

            $plan->definition->usesSoftDeletes() ? $loser->forceDelete() : $loser->delete();
        }

        return $soft ? 'soft' : 'hard';
    }

    /**
     * @param  array<string, mixed>  $before
     * @return array<string, array{from: mixed, to: mixed, source: int|string}>
     */
    private function applyValues(MergePlan $plan, Model $survivor, array $before): array
    {
        $changes = [];
        $attributes = $survivor->getAttributes();

        foreach ($plan->takenFromLosers() as $attribute => $sourceKey) {
            $source = $plan->record($sourceKey);
            $raw = $source->getAttributes();
            $value = array_key_exists($attribute, $raw) ? $raw[$attribute] : null;
            $current = $before[$attribute] ?? null;

            if ($value === $current) {
                continue;
            }

            $attributes[$attribute] = $value;
            $changes[$attribute] = ['from' => $current, 'to' => $value, 'source' => $sourceKey];
        }

        if ($changes !== []) {
            $survivor->setRawAttributes($attributes);
            $survivor->save();
        }

        return $changes;
    }

    private function isTrashed(Model $record): bool
    {
        return method_exists($record, 'trashed') && $record->trashed();
    }
}
