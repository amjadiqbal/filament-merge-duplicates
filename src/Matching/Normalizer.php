<?php

declare(strict_types=1);

namespace AmjadIqbal\FilamentMergeDuplicates\Matching;

use Closure;
use InvalidArgumentException;
use Normalizer as IntlNormalizer;

/**
 * Turns a raw column value into a comparable key.
 */
final class Normalizer
{
    /**
     * @var array<string, Closure(mixed): ?string>
     */
    private static array $custom = [];

    /**
     * Register a named normalizer, usable in MatchRule::normalize('name').
     *
     * @param  Closure(mixed): ?string  $callback
     */
    public static function extend(string $name, Closure $callback): void
    {
        self::$custom[$name] = $callback;
    }

    public static function flush(): void
    {
        self::$custom = [];
    }

    /**
     * @param  string|Closure(mixed): ?string  $normalizer
     */
    public static function apply(string|Closure $normalizer, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($normalizer instanceof Closure) {
            return self::blankToNull($normalizer($value));
        }

        if (isset(self::$custom[$normalizer])) {
            return self::blankToNull((self::$custom[$normalizer])($value));
        }

        $string = self::stringify($value);

        return self::blankToNull(match ($normalizer) {
            'none', 'raw' => $string,
            'default', 'text' => self::text($string),
            'email' => self::email($string),
            'digits', 'phone' => self::digits($string),
            'alphanumeric' => preg_replace('/[^a-z0-9]/', '', self::text($string)),
            'name' => self::name($string),
            default => throw new InvalidArgumentException("Unknown normalizer [{$normalizer}]."),
        });
    }

    /**
     * Lower case, accents folded, punctuation dropped, whitespace collapsed.
     */
    public static function text(string $value): string
    {
        $value = self::fold($value);
        $value = mb_strtolower($value);
        $value = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /**
     * Like text(), with the words sorted, so "Smith, John" equals "John Smith".
     */
    public static function name(string $value): string
    {
        $words = array_filter(explode(' ', self::text($value)), fn (string $word): bool => $word !== '');
        sort($words);

        return implode(' ', $words);
    }

    public static function email(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    private static function fold(string $value): string
    {
        if (class_exists(IntlNormalizer::class)) {
            $decomposed = IntlNormalizer::normalize($value, IntlNormalizer::FORM_D);

            if (is_string($decomposed)) {
                return preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $value;
            }
        }

        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return is_string($converted) && $converted !== '' ? $converted : $value;
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \Stringable => (string) $value,
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }

    private static function blankToNull(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
