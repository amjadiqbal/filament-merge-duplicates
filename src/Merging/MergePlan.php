<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Merging;

use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What one merge will do: which record stays, which records go, and where each kept value comes from.
 */
final class MergePlan
{
    /**
     * @param  Collection<int, Model>  $losers
     * @param  array<string, int|string>  $sources  attribute => key of the record whose value wins
     * @param  list<string>  $relations
     */
    public function __construct(
        public readonly MergeDefinition $definition,
        public readonly Model $survivor,
        public readonly Collection $losers,
        public readonly array $sources = [],
        public readonly array $relations = [],
    ) {
        if ($losers->isEmpty()) {
            throw MergeException::needsTwoRecords();
        }

        $max = (int) config('merge-duplicates.max_records_per_merge', 10);

        if ($losers->count() + 1 > $max) {
            throw MergeException::tooManyRecords($max);
        }

        foreach ($losers as $loser) {
            if ($loser::class !== $survivor::class || $loser::class !== $definition->model) {
                throw MergeException::mixedModels();
            }

            if ((string) $loser->getKey() === (string) $survivor->getKey()) {
                throw MergeException::survivorIsLoser();
            }
        }

        $known = $this->records()->map(fn (Model $record): string => (string) $record->getKey())->all();

        foreach ($sources as $attribute => $key) {
            if (! in_array((string) $key, $known, true)) {
                throw MergeException::unknownSource((string) $attribute);
            }
        }
    }

    /**
     * Keep $survivor, take every relation the definition allows, and choose each attribute's winner:
     * the survivor's value, or the first loser's value when the survivor's is blank.
     *
     * @param  iterable<Model>  $losers
     * @param  array<string, int|string>  $sources  overrides
     */
    public static function make(MergeDefinition $definition, Model $survivor, iterable $losers, array $sources = []): self
    {
        $losers = collect($losers)->values();

        $defaults = [];

        foreach ($definition->getAttributes() as $attribute) {
            $defaults[$attribute] = self::defaultSource($survivor, $losers, $attribute);
        }

        return new self(
            $definition,
            $survivor,
            $losers,
            array_merge($defaults, $sources),
            $definition->getRelations(),
        );
    }

    /**
     * @param  Collection<int, Model>  $losers
     */
    public static function defaultSource(Model $survivor, Collection $losers, string $attribute): int|string
    {
        if (! self::isBlank($survivor->getAttribute($attribute))) {
            return $survivor->getKey();
        }

        foreach ($losers as $loser) {
            if (! self::isBlank($loser->getAttribute($attribute))) {
                return $loser->getKey();
            }
        }

        return $survivor->getKey();
    }

    public static function isBlank(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && trim($value) === '')
            || (is_array($value) && $value === []);
    }

    /**
     * @return Collection<int, Model>
     */
    public function records(): Collection
    {
        return collect([$this->survivor])->concat($this->losers)->values();
    }

    public function record(int|string $key): Model
    {
        /** @var Model */
        return $this->records()->first(fn (Model $record): bool => (string) $record->getKey() === (string) $key);
    }

    /**
     * Attributes whose kept value comes from a loser.
     *
     * @return array<string, int|string>
     */
    public function takenFromLosers(): array
    {
        return array_filter(
            $this->sources,
            fn (int|string $key): bool => (string) $key !== (string) $this->survivor->getKey(),
        );
    }
}
