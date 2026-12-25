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

    public function count(): int
    {
        return count($this->keys);
    }
}
