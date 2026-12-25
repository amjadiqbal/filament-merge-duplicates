<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Matching;

/**
 * A set of records that the rules say are the same thing.
 */
final class DuplicateGroup
{
    /**
     * @param  list<int|string>  $keys
     * @param  list<string>  $reasons  labels of the rules that matched
     */
    public function __construct(
        public readonly array $keys,
        public readonly array $reasons,
        public readonly float $score = 1.0,
    ) {}

    public function id(): string
    {
        $keys = array_map('strval', $this->keys);
        sort($keys);

        return substr(sha1(implode(',', $keys)), 0, 16);
    }

    /**
     * Plain data, safe for caches that refuse to unserialize objects
     * (Laravel 13's cache.serializable_classes).
     *
     * @return array{keys: list<int|string>, reasons: list<string>, score: float}
     */
    public function toArray(): array
    {
        return ['keys' => $this->keys, 'reasons' => $this->reasons, 'score' => $this->score];
    }

    /**
     * @param  array{keys?: list<int|string>, reasons?: list<string>, score?: float|int}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            array_values($data['keys'] ?? []),
            array_values($data['reasons'] ?? []),
            (float) ($data['score'] ?? 1.0),
        );
    }

    public function count(): int
    {
        return count($this->keys);
    }
}
