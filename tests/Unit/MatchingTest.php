<?php

declare(strict_types=1);

use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateFinder;
use AmjadIqbal\FilamentMergeDuplicates\Matching\MatchRule;
use AmjadIqbal\FilamentMergeDuplicates\Matching\Normalizer;
use AmjadIqbal\FilamentMergeDuplicates\Matching\Similarity;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Customer;

it('normalizes values for matching', function (): void {
    expect(Normalizer::apply('email', '  Jane@Example.COM '))->toBe('jane@example.com')
        ->and(Normalizer::apply('digits', '+1 (555) 010-2030'))->toBe('15550102030')
        ->and(Normalizer::apply('text', '  Café   Müller, GmbH '))->toBe('cafe muller gmbh')
        ->and(Normalizer::apply('name', 'Smith, John'))->toBe(Normalizer::apply('name', 'john smith'))
        ->and(Normalizer::apply('text', '   '))->toBeNull()
        ->and(Normalizer::apply('text', null))->toBeNull();
});

it('accepts custom normalizers', function (): void {
    Normalizer::extend('domain', fn (mixed $value): string => strtolower((string) parse_url((string) $value, PHP_URL_HOST)));

    expect(Normalizer::apply('domain', 'https://WWW.Acme.test/about'))->toBe('www.acme.test');
});

it('rejects unknown normalizers', function (): void {
    Normalizer::apply('nope', 'x');
})->throws(InvalidArgumentException::class);

it('scores similar strings high and different strings low', function (): void {
    expect(Similarity::jaroWinkler('martha', 'marhta'))->toBeGreaterThan(0.95)
        ->and(Similarity::jaroWinkler('jon smith', 'john smith'))->toBeGreaterThan(0.9)
        ->and(Similarity::jaroWinkler('alice', 'zebra'))->toBeLessThan(0.6)
        ->and(Similarity::jaroWinkler('same', 'same'))->toBe(1.0)
        ->and(Similarity::jaroWinkler('', 'x'))->toBe(0.0);
});

it('needs every column of a rule and never matches blanks', function (): void {
    $rule = MatchRule::exact(['name', 'city']);

    expect($rule->keyFor(['name' => 'Ann', 'city' => null]))->toBeNull()
        ->and($rule->matches($rule->keyFor(['name' => 'Ann', 'city' => 'Oslo']), $rule->keyFor(['name' => ' ann ', 'city' => 'OSLO'])))->toBeTrue()
        ->and($rule->matches(null, null))->toBeFalse();
});

it('validates fuzzy thresholds', function (): void {
    MatchRule::fuzzy('name', 1.5);
})->throws(InvalidArgumentException::class);

it('groups rows by exact and fuzzy rules, joining chains', function (): void {
    $definition = MergeDefinition::for(Customer::class);

    $groups = DuplicateFinder::for($definition)->groupRows([
        1 => ['id' => 1, 'name' => 'Jane Doe', 'email' => 'JANE@x.test', 'phone' => null],
        2 => ['id' => 2, 'name' => 'Janet Q', 'email' => 'jane@x.test', 'phone' => '555 0101'],
        3 => ['id' => 3, 'name' => 'Someone Else', 'email' => null, 'phone' => '(555) 0101'],
        4 => ['id' => 4, 'name' => 'Robert Brown', 'email' => 'rob@x.test', 'phone' => null],
        5 => ['id' => 5, 'name' => 'Robert Browne', 'email' => null, 'phone' => null],
        6 => ['id' => 6, 'name' => 'Unique Person', 'email' => 'u@x.test', 'phone' => null],
    ]);

    expect($groups)->toHaveCount(2);

    $keys = $groups->map(fn ($group) => $group->keys)->all();

    expect($keys)->toContain([1, 2, 3])
        ->and($keys)->toContain([4, 5]);

    $fuzzy = $groups->first(fn ($group) => $group->keys === [4, 5]);
    expect($fuzzy->reasons)->toBe(['Similar name'])
        ->and($fuzzy->score)->toBeLessThan(1.0);
});

it('stops fuzzy scans at the comparison budget', function (): void {
    config()->set('merge-duplicates.scan.max_fuzzy_comparisons', 3);

    $rows = [];
    foreach (range(1, 10) as $i) {
        $rows[$i] = ['id' => $i, 'name' => "Anna Smith {$i}"];
    }

    $finder = DuplicateFinder::for(MergeDefinition::for(Customer::class)->match([MatchRule::fuzzy('name', 0.8)]));
    $finder->groupRows($rows);

    expect($finder->wasTruncated())->toBeTrue();
});

it('discovers movable relations from return types', function (): void {
    expect(MergeDefinition::discoverRelations(Customer::class))
        ->toEqualCanonicalizing(['orders', 'profile', 'comments', 'groups', 'tags']);
});

it('offers fillable attributes minus hidden and keys', function (): void {
    expect(MergeDefinition::for(Customer::class)->exceptAttributes(['meta'])->getAttributes())
        ->toBe(['name', 'email', 'phone', 'city', 'notes', 'vip', 'country_id']);
});
