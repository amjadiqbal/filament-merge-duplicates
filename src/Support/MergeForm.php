<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Support;

use AmjadIqbal\FilamentMergeDuplicates\Merging\MergePlan;
use AmjadIqbal\FilamentMergeDuplicates\Merging\RelationMover;
use BackedEnum;
use DateTimeInterface;
use Filament\Forms\Components\ViewField;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;
use UnitEnum;

/**
 * Builds the compare grid and turns its state back into a MergePlan. Shared by every merge action.
 */
final class MergeForm
{
    public const FIELD = 'merge';

    /**
     * @param  Collection<int, Model>  $records
     */
    public static function field(MergeDefinition $definition, Collection $records, ?Model $survivor = null): ViewField
    {
        return ViewField::make(self::FIELD)
            ->hiddenLabel()
            ->view('merge-duplicates::components.compare-grid')
            ->viewData(['grid' => self::grid($definition, $records, $survivor ?? self::suggestSurvivor($definition, $records))]);
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return array{survivor: string, sources: array<string, string>}
     */
    public static function defaults(MergeDefinition $definition, Collection $records, ?Model $survivor = null): array
    {
        $survivor ??= self::suggestSurvivor($definition, $records);
        $losers = $records->reject(fn (Model $record): bool => self::key($record) === self::key($survivor))->values();

        $sources = [];

        foreach (self::differingAttributes($definition, $records) as $attribute) {
            $sources[$attribute] = (string) MergePlan::defaultSource($survivor, $losers, $attribute);
        }

        return ['survivor' => self::key($survivor), 'sources' => $sources];
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  array<string, mixed>|null  $state
     */
    public static function plan(MergeDefinition $definition, Collection $records, ?array $state): MergePlan
    {
        $byKey = $records->keyBy(fn (Model $record): string => self::key($record));
        $survivorKey = (string) ($state['survivor'] ?? '');
        $survivor = $byKey->get($survivorKey) ?? self::suggestSurvivor($definition, $records);
        $losers = $records->reject(fn (Model $record): bool => self::key($record) === self::key($survivor))->values();

        $allowed = array_flip($definition->getAttributes());
        $sources = [];

        foreach ((array) ($state['sources'] ?? []) as $attribute => $key) {
            if (isset($allowed[$attribute]) && $byKey->has((string) $key)) {
                $sources[(string) $attribute] = $byKey->get((string) $key)->getKey();
            }
        }

        return MergePlan::make($definition, $survivor, $losers, $sources);
    }

    /**
     * The record with the most filled-in attributes; the oldest one on a tie.
     *
     * @param  Collection<int, Model>  $records
     */
    public static function suggestSurvivor(MergeDefinition $definition, Collection $records): Model
    {
        $attributes = $definition->getAttributes();

        /** @var Model */
        return $records
            ->sortBy(fn (Model $record): array => [
                -collect($attributes)->reject(fn (string $attribute): bool => MergePlan::isBlank($record->getAttribute($attribute)))->count(),
                (string) ($record->getAttribute($record->getCreatedAtColumn() ?? 'created_at') ?? ''),
                str_pad((string) $record->getKey(), 20, '0', STR_PAD_LEFT),
            ])
            ->first();
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return array<string, mixed>
     */
    public static function grid(MergeDefinition $definition, Collection $records, Model $survivor): array
    {
        $records = $records->sortBy(fn (Model $record): int => self::key($record) === self::key($survivor) ? 0 : 1)->values();
        $differing = self::differingAttributes($definition, $records);

        $rows = [];
        $blank = [];

        foreach ($differing as $attribute) {
            $values = [];

            foreach ($records as $record) {
                $value = $record->getAttribute($attribute);
                $values[self::key($record)] = self::display($value);
                $blank[$attribute][self::key($record)] = MergePlan::isBlank($value);
            }

            $rows[] = [
                'attribute' => $attribute,
                'label' => $definition->getLabel($attribute),
                'values' => $values,
            ];
        }

        $mover = new RelationMover;
        $relations = [];

        foreach ($definition->getRelations() as $relation) {
            $counts = [];
            $titles = [];

            foreach ($records as $record) {
                try {
                    $count = $mover->count($record, $relation);
                } catch (Throwable) {
                    $count = 0;
                }

                if ($count > 0) {
                    $counts[self::key($record)] = $count;
                    $titles[self::key($record)] = $definition->getTitle($record);
                }
            }

            if ($counts !== []) {
                $relations[] = ['label' => Str::headline($relation), 'counts' => $counts, 'titles' => $titles];
            }
        }

        return [
            'records' => $records->map(fn (Model $record): array => [
                'key' => self::key($record),
                'title' => $definition->getTitle($record),
                'meta' => self::meta($record),
                'is_default_survivor' => self::key($record) === self::key($survivor),
            ])->all(),
            'rows' => $rows,
            'identical' => count($definition->getAttributes()) - count($differing),
            'blank' => $blank,
            'relations' => $relations,
        ];
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return list<string>
     */
    public static function differingAttributes(MergeDefinition $definition, Collection $records): array
    {
        $differing = [];

        foreach ($definition->getAttributes() as $attribute) {
            $seen = $records
                ->map(fn (Model $record): string => self::comparable($record->getAttributes()[$attribute] ?? null))
                ->unique();

            if ($seen->count() > 1) {
                $differing[] = $attribute;
            }
        }

        return $differing;
    }

    public static function key(Model $record): string
    {
        return (string) $record->getKey();
    }

    public static function display(mixed $value): ?string
    {
        if (MergePlan::isBlank($value)) {
            return null;
        }

        $text = match (true) {
            is_bool($value) => $value ? __('Yes') : __('No'),
            $value instanceof HasLabel => (string) $value->getLabel(),
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            is_scalar($value) => (string) $value,
            $value instanceof \Stringable => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };

        return Str::limit($text, 400);
    }

    private static function comparable(mixed $raw): string
    {
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return '';
        }

        return is_scalar($raw) ? (string) $raw : (string) json_encode($raw);
    }

    private static function meta(Model $record): string
    {
        $created = $record->getAttribute($record->getCreatedAtColumn() ?? 'created_at');

        $parts = ['#'.$record->getKey()];

        if ($created instanceof DateTimeInterface) {
            $parts[] = __('merge-duplicates::merge-duplicates.modal.created', ['date' => Carbon::instance($created)->locale(app()->getLocale())->isoFormat('ll')]);
        }

        return implode(' · ', $parts);
    }
}
