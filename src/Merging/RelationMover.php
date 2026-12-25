<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Merging;

use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Re-points a loser's related rows at the survivor, and records exactly what it did so undo can
 * put every row back.
 *
 * Every move is a plain query-builder update: no model events fire for the related rows.
 */
final class RelationMover
{
    /**
     * @return array<string, mixed>|null a move entry for the merge log, or null when nothing moved
     */
    public function move(Model $survivor, Model $loser, string $name): ?array
    {
        $relation = $this->relation($survivor, $name);

        return match (true) {
            $relation instanceof BelongsToMany => $this->moveBelongsToMany($relation, $survivor, $loser, $name),
            $relation instanceof HasOneOrMany => $this->moveHasOneOrMany($relation, $survivor, $loser, $name),
            default => throw MergeException::unsupportedRelation($survivor, $name),
        };
    }

    /**
     * How many related rows a record would hand over through one relation (for the preview).
     */
    public function count(Model $loser, string $name): int
    {
        $relation = $this->relation($loser, $name);

        return match (true) {
            $relation instanceof BelongsToMany => $this->pivotQuery($relation, $loser)->count(),
            $relation instanceof HasOneOrMany => $this->hasQuery($relation, $loser)->count(),
            default => 0,
        };
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    public function undo(ConnectionInterface $connection, array $entry): void
    {
        $query = fn (): QueryBuilder => $connection->table($entry['table']);

        if ($entry['kind'] === 'has') {
            foreach (array_chunk($entry['keys'], 500) as $keys) {
                $query()
                    ->whereIn($entry['key_name'], $keys)
                    ->where($entry['foreign_key'], $entry['to'])
                    ->update([$entry['foreign_key'] => $entry['from']]);
            }

            return;
        }

        foreach ($entry['moved'] as $relatedKey) {
            $this->pivotRowQuery($query(), $entry, $entry['to'], $relatedKey)
                ->update([$entry['foreign_pivot_key'] => $entry['from']]);
        }

        foreach ($entry['dropped'] as $row) {
            $query()->insert($row);
        }
    }

    private function relation(Model $model, string $name): Relation
    {
        if (! method_exists($model, $name)) {
            throw MergeException::unknownRelation($model, $name);
        }

        $relation = $model->{$name}();

        if (! $relation instanceof Relation || ! MergeDefinition::isMovable($relation)) {
            throw MergeException::unsupportedRelation($model, $name);
        }

        return $relation;
    }

    /**
     * @param  HasOneOrMany<Model, Model, mixed>  $relation
     * @return array<string, mixed>|null
     */
    private function moveHasOneOrMany(HasOneOrMany $relation, Model $survivor, Model $loser, string $name): ?array
    {
        $related = $relation->getRelated();
        $keyName = $related->getKeyName();
        $foreignKey = $relation->getForeignKeyName();
        $from = $loser->getAttribute($relation->getLocalKeyName());
        $to = $survivor->getAttribute($relation->getLocalKeyName());

        $query = $this->hasQuery($relation, $loser);
        $keys = $query->pluck($keyName)->all();

        if ($keys === []) {
            return null;
        }

        if (($relation instanceof HasOne || $relation instanceof MorphOne)
            && $this->hasQuery($relation, $survivor)->exists()) {
            // The kept record already has its one related row; the loser's stays with the loser.
            return null;
        }

        foreach (array_chunk($keys, 500) as $chunk) {
            $related->getConnection()->table($related->getTable())
                ->whereIn($keyName, $chunk)
                ->update([$foreignKey => $to]);
        }

        return [
            'relation' => $name,
            'kind' => 'has',
            'table' => $related->getTable(),
            'key_name' => $keyName,
            'foreign_key' => $foreignKey,
            'from' => $from,
            'to' => $to,
            'keys' => $keys,
        ];
    }

    /**
     * @param  BelongsToMany<Model, Model>  $relation
     * @return array<string, mixed>|null
     */
    private function moveBelongsToMany(BelongsToMany $relation, Model $survivor, Model $loser, string $name): ?array
    {
        $foreignPivotKey = $relation->getForeignPivotKeyName();
        $relatedPivotKey = $relation->getRelatedPivotKeyName();
        $from = $loser->getAttribute($relation->getParentKeyName());
        $to = $survivor->getAttribute($relation->getParentKeyName());

        $rows = $this->pivotQuery($relation, $loser)->get()->map(fn (object $row): array => (array) $row)->all();

        if ($rows === []) {
            return null;
        }

        $existing = $this->pivotQuery($relation, $survivor)
            ->pluck($relatedPivotKey)
            ->map(fn (mixed $key): string => (string) $key)
            ->flip()
            ->all();

        $entry = [
            'relation' => $name,
            'kind' => 'pivot',
            'table' => $relation->getTable(),
            'foreign_pivot_key' => $foreignPivotKey,
            'related_pivot_key' => $relatedPivotKey,
            'morph_type' => $relation instanceof MorphToMany ? $relation->getMorphType() : null,
            'morph_class' => $relation instanceof MorphToMany ? $relation->getMorphClass() : null,
            'from' => $from,
            'to' => $to,
            'moved' => [],
            'dropped' => [],
        ];

        $connection = $relation->getParent()->getConnection();

        foreach ($rows as $row) {
            $relatedKey = $row[$relatedPivotKey];
            $rowQuery = $this->pivotRowQuery($connection->table($entry['table']), $entry, $from, $relatedKey);

            if (isset($existing[(string) $relatedKey])) {
                // Both records were linked to the same row: keep the survivor's link and its pivot data.
                $rowQuery->delete();
                $entry['dropped'][] = $row;

                continue;
            }

            $rowQuery->update([$foreignPivotKey => $to]);
            $existing[(string) $relatedKey] = true;
            $entry['moved'][] = $relatedKey;
        }

        return $entry;
    }

    /**
     * @param  HasOneOrMany<Model, Model, mixed>  $relation
     * @return Builder<Model>
     */
    private function hasQuery(HasOneOrMany $relation, Model $parent): Builder
    {
        $query = $relation->getRelated()->newQueryWithoutScopes()
            ->where($relation->getForeignKeyName(), $parent->getAttribute($relation->getLocalKeyName()));

        if ($relation instanceof MorphOneOrMany) {
            $query->where($relation->getMorphType(), $relation->getMorphClass());
        }

        return $query;
    }

    /**
     * @param  BelongsToMany<Model, Model>  $relation
     */
    private function pivotQuery(BelongsToMany $relation, Model $parent): QueryBuilder
    {
        $query = $relation->getParent()->getConnection()->table($relation->getTable())
            ->where($relation->getForeignPivotKeyName(), $parent->getAttribute($relation->getParentKeyName()));

        if ($relation instanceof MorphToMany) {
            $query->where($relation->getMorphType(), $relation->getMorphClass());
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function pivotRowQuery(QueryBuilder $query, array $entry, mixed $parentKey, mixed $relatedKey): QueryBuilder
    {
        $query->where($entry['foreign_pivot_key'], $parentKey)
            ->where($entry['related_pivot_key'], $relatedKey);

        if ($entry['morph_type'] !== null) {
            $query->where($entry['morph_type'], $entry['morph_class']);
        }

        return $query;
    }
}
