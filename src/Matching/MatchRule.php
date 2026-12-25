<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Matching;

use Closure;
use InvalidArgumentException;

/**
 * One way two records count as duplicates. Rules are OR-ed; the columns inside one rule are AND-ed.
 *
 *     MatchRule::exact('email')->normalize('email')
 *     MatchRule::exact(['first_name', 'last_name', 'company_id'])
 *     MatchRule::fuzzy('name', threshold: 0.9)
 */
final class MatchRule
{
    /**
     * @var array<string, string|Closure(mixed): ?string>
     */
    private array $normalizers = [];

    private ?string $label = null;

    /**
     * @param  list<string>  $columns
     */
    private function __construct(
        public readonly string $type,
        public readonly array $columns,
        public readonly float $threshold = 1.0,
    ) {
        if ($columns === []) {
            throw new InvalidArgumentException('A match rule needs at least one column.');
        }

        if ($threshold <= 0 || $threshold > 1) {
            throw new InvalidArgumentException('A fuzzy threshold must be above 0 and at most 1.');
        }
    }

    /**
     * @param  string|array<int, string>  $columns
     */
    public static function exact(string|array $columns): self
    {
        return new self('exact', array_values((array) $columns));
    }

    /**
     * Matches when the joined, normalized columns are at least $threshold similar (Jaro-Winkler).
     *
     * @param  string|array<int, string>  $columns
     */
    public static function fuzzy(string|array $columns, float $threshold = 0.9): self
    {
        return (new self('fuzzy', array_values((array) $columns), $threshold))->normalize('name');
    }

    /**
     * Use one normalizer for every column, or pass [column => normalizer].
     * Built in: default, text, name, email, digits (phone), alphanumeric, raw.
     *
     * @param  string|Closure(mixed): ?string|array<string, string|Closure(mixed): ?string>  $normalizer
     */
    public function normalize(string|Closure|array $normalizer): self
    {
        if (is_array($normalizer)) {
            $this->normalizers = [...$this->normalizers, ...$normalizer];

            return $this;
        }

        foreach ($this->columns as $column) {
            $this->normalizers[$column] = $normalizer;
        }

        return $this;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        $columns = implode(' + ', array_map(
            fn (string $column): string => str_replace('_', ' ', $column),
            $this->columns,
        ));

        return $this->type === 'exact'
            ? __('merge-duplicates::merge-duplicates.rules.exact', ['columns' => $columns])
            : __('merge-duplicates::merge-duplicates.rules.fuzzy', ['columns' => $columns]);
    }

    public function isFuzzy(): bool
    {
        return $this->type === 'fuzzy';
    }

    /**
     * The comparable key for a row, or null when any column is blank (blank never matches).
     *
     * @param  array<string, mixed>  $row
     */
    public function keyFor(array $row): ?string
    {
        $parts = [];

        foreach ($this->columns as $column) {
            $value = Normalizer::apply($this->normalizers[$column] ?? 'default', $row[$column] ?? null);

            if ($value === null) {
                return null;
            }

            $parts[] = $value;
        }

        return implode($this->isFuzzy() ? ' ' : "\u{1F}", $parts);
    }

    public function matches(?string $keyA, ?string $keyB): bool
    {
        if ($keyA === null || $keyB === null) {
            return false;
        }

        if (! $this->isFuzzy()) {
            return $keyA === $keyB;
        }

        return Similarity::jaroWinkler($keyA, $keyB) >= $this->threshold;
    }
}
