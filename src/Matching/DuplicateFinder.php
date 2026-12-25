<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Matching;

use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Scans a model's table and groups duplicate records by the definition's rules.
 *
 * Exact rules bucket every record by its key, so they scale to large tables. Fuzzy rules only
 * compare records that share a phonetic block key, and stop at the configured comparison budget.
 */
final class DuplicateFinder
{
    private int $comparisons = 0;

    private bool $truncated = false;

    private bool $scanTruncated = false;

    public function __construct(private readonly MergeDefinition $definition) {}

    public static function for(MergeDefinition $definition): self
    {
        return new self($definition);
    }

    /**
     * @return Collection<int, DuplicateGroup>
     */
    public function groups(): Collection
    {
        $rows = $this->rows();

        return $this->groupRows($rows);
    }

    /**
     * Records that duplicate one given record, best first.
     *
     * @return Collection<int, int|string>
     */
    public function duplicatesOf(Model $record): Collection
    {
        foreach ($this->groups() as $group) {
            if (in_array((string) $record->getKey(), array_map('strval', $group->keys), true)) {
                return collect($group->keys)
                    ->reject(fn (int|string $key): bool => (string) $key === (string) $record->getKey())
                    ->values();
            }
        }

        return collect();
    }

    public function wasTruncated(): bool
    {
        return $this->truncated || $this->scanTruncated;
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $rows  key => column values
     * @return Collection<int, DuplicateGroup>
     */
    public function groupRows(array $rows): Collection
    {
        $rules = $this->definition->getRules();

        if ($rules === []) {
            throw new InvalidArgumentException('Add at least one MatchRule before scanning for duplicates.');
        }

        $this->comparisons = 0;
        $this->truncated = false;

        $parent = [];
        $edgeReasons = [];
        $edgeScores = [];

        $find = function (string $key) use (&$parent): string {
            while ($parent[$key] !== $key) {
                $parent[$key] = $parent[$parent[$key]];
                $key = $parent[$key];
            }

            return $key;
        };

        $union = function (string $a, string $b, string $reason, float $score) use (&$parent, &$edgeReasons, &$edgeScores, $find): void {
            $parent[$a] ??= $a;
            $parent[$b] ??= $b;
            $rootA = $find($a);
            $rootB = $find($b);

            $edgeReasons[$a][$reason] = true;
            $edgeReasons[$b][$reason] = true;
            $edgeScores[$a] = min($edgeScores[$a] ?? 1.0, $score);
            $edgeScores[$b] = min($edgeScores[$b] ?? 1.0, $score);

            if ($rootA !== $rootB) {
                $parent[$rootB] = $rootA;
            }
        };

        $originalKeys = [];

        foreach (array_keys($rows) as $key) {
            $originalKeys[(string) $key] = $key;
        }

        $budget = (int) config('merge-duplicates.scan.max_fuzzy_comparisons', 2_000_000);

        foreach ($rules as $rule) {
            $keys = [];

            foreach ($rows as $recordKey => $row) {
                $matchKey = $rule->keyFor($row);

                if ($matchKey !== null) {
                    $keys[(string) $recordKey] = $matchKey;
                }
            }

            if (! $rule->isFuzzy()) {
                $buckets = [];

                foreach ($keys as $recordKey => $matchKey) {
                    $buckets[$matchKey][] = (string) $recordKey;
                }

                foreach ($buckets as $members) {
                    for ($i = 1; $i < count($members); $i++) {
                        $union($members[0], $members[$i], $rule->getLabel(), 1.0);
                    }
                }

                continue;
            }

            $blocks = [];

            foreach ($keys as $recordKey => $matchKey) {
                foreach (Similarity::blockKeys($matchKey) as $block) {
                    $blocks[$block][] = (string) $recordKey;
                }
            }

            $seen = [];

            foreach ($blocks as $members) {
                $size = count($members);

                for ($i = 0; $i < $size; $i++) {
                    for ($j = $i + 1; $j < $size; $j++) {
                        $a = $members[$i];
                        $b = $members[$j];
                        $pair = $a < $b ? "{$a}|{$b}" : "{$b}|{$a}";

                        if (isset($seen[$pair])) {
                            continue;
                        }

                        $seen[$pair] = true;

                        if (++$this->comparisons > $budget) {
                            $this->truncated = true;

                            break 3;
                        }

                        $score = $keys[$a] === $keys[$b] ? 1.0 : Similarity::jaroWinkler($keys[$a], $keys[$b]);

                        if ($score >= $rule->threshold) {
                            $union($a, $b, $rule->getLabel(), $score);
                        }
                    }
                }
            }
        }

        $groups = [];

        foreach (array_keys($parent) as $key) {
            $groups[$find((string) $key)][] = (string) $key;
        }

        return collect($groups)
            ->filter(fn (array $members): bool => count($members) > 1)
            ->map(function (array $members) use ($edgeReasons, $edgeScores, $originalKeys): DuplicateGroup {
                $reasons = [];
                $score = 1.0;

                foreach ($members as $member) {
                    $reasons += $edgeReasons[$member] ?? [];
                    $score = min($score, $edgeScores[$member] ?? 1.0);
                }

                $keys = array_map(fn (string $member): int|string => $originalKeys[$member] ?? $member, $members);
                sort($keys);

                return new DuplicateGroup($keys, array_keys($reasons), round($score, 3));
            })
            ->sortByDesc(fn (DuplicateGroup $group): float => $group->score * 1000 + $group->count())
            ->values();
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    private function rows(): array
    {
        $model = $this->definition->newModel();
        $keyName = $model->getKeyName();

        $columns = collect($this->definition->getRules())
            ->flatMap(fn (MatchRule $rule): array => $rule->columns)
            ->push($keyName)
            ->unique()
            ->values()
            ->all();

        $limit = (int) config('merge-duplicates.scan.max_records', 100_000);
        $rows = [];

        $this->definition->newQuery()
            ->toBase()
            ->select(array_map(fn (string $column): string => $model->qualifyColumn($column), $columns))
            ->lazyById(1000, $model->qualifyColumn($keyName), $keyName)
            ->take($limit)
            ->each(function (object $row) use (&$rows, $keyName): void {
                $row = (array) $row;
                $rows[$row[$keyName]] = $row;
            });

        $this->scanTruncated = count($rows) >= $limit;

        return $rows;
    }
}
