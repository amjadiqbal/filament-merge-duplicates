<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Matching;

/**
 * Jaro-Winkler similarity, 0 (different) to 1 (equal). Works on UTF-8 strings.
 */
final class Similarity
{
    public static function jaroWinkler(string $a, string $b, float $prefixScale = 0.1): float
    {
        if ($a === $b) {
            return 1.0;
        }

        $s1 = mb_str_split($a);
        $s2 = mb_str_split($b);
        $len1 = count($s1);
        $len2 = count($s2);

        if ($len1 === 0 || $len2 === 0) {
            return 0.0;
        }

        $window = max(0, intdiv(max($len1, $len2), 2) - 1);
        $matched1 = array_fill(0, $len1, false);
        $matched2 = array_fill(0, $len2, false);
        $matches = 0;

        for ($i = 0; $i < $len1; $i++) {
            $start = max(0, $i - $window);
            $end = min($i + $window + 1, $len2);

            for ($j = $start; $j < $end; $j++) {
                if ($matched2[$j] || $s1[$i] !== $s2[$j]) {
                    continue;
                }

                $matched1[$i] = true;
                $matched2[$j] = true;
                $matches++;

                break;
            }
        }

        if ($matches === 0) {
            return 0.0;
        }

        $transpositions = 0;
        $k = 0;

        for ($i = 0; $i < $len1; $i++) {
            if (! $matched1[$i]) {
                continue;
            }

            while (! $matched2[$k]) {
                $k++;
            }

            if ($s1[$i] !== $s2[$k]) {
                $transpositions++;
            }

            $k++;
        }

        $jaro = (($matches / $len1) + ($matches / $len2) + (($matches - $transpositions / 2) / $matches)) / 3;

        $prefix = 0;

        for ($i = 0; $i < min(4, $len1, $len2); $i++) {
            if ($s1[$i] !== $s2[$i]) {
                break;
            }

            $prefix++;
        }

        return $jaro + $prefix * $prefixScale * (1 - $jaro);
    }

    /**
     * Phonetic blocking keys for fuzzy scans: records only get compared when they share a key.
     * One key per word, so a typo in one word still leaves the others to meet on.
     *
     * @return list<string>
     */
    public static function blockKeys(string $normalized): array
    {
        $keys = [];

        foreach (explode(' ', $normalized) as $word) {
            if ($word === '') {
                continue;
            }

            $ascii = preg_replace('/[^a-z0-9]/', '', strtolower($word)) ?? '';
            $key = $ascii !== '' && ! ctype_digit($ascii) ? metaphone($ascii) : '';
            $keys[] = $key !== '' ? $key : mb_substr($word, 0, 3);
        }

        return array_values(array_unique($keys));
    }
}
