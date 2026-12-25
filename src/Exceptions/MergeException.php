<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Exceptions;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

final class MergeException extends RuntimeException
{
    public static function needsTwoRecords(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.needs_two'));
    }

    public static function tooManyRecords(int $max): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.too_many', ['max' => $max]));
    }

    public static function mixedModels(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.mixed_models'));
    }

    public static function survivorIsLoser(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.survivor_is_loser'));
    }

    public static function unknownSource(string $attribute): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.unknown_source', ['attribute' => $attribute]));
    }

    public static function unknownRelation(Model $model, string $relation): self
    {
        return new self(sprintf('[%s] has no relation [%s].', $model::class, $relation));
    }

    public static function unsupportedRelation(Model $model, string $relation): self
    {
        return new self(sprintf(
            'Relation [%s::%s] cannot be moved. Use HasMany, HasOne, MorphMany, MorphOne, BelongsToMany or MorphToMany.',
            $model::class,
            $relation,
        ));
    }

    public static function cancelled(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.cancelled'));
    }

    public static function unauthorized(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.unauthorized'));
    }

    public static function alreadyUndone(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.already_undone'));
    }

    public static function newerMergeExists(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.newer_merge'));
    }

    public static function survivorMissing(): self
    {
        return new self(__('merge-duplicates::merge-duplicates.errors.survivor_missing'));
    }
}
