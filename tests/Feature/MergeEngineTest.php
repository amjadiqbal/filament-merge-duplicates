<?php

declare(strict_types=1);

use AmjadIqbal\FilamentMergeDuplicates\Events\MergeUndone;
use AmjadIqbal\FilamentMergeDuplicates\Events\RecordsMerged;
use AmjadIqbal\FilamentMergeDuplicates\Events\RecordsMerging;
use AmjadIqbal\FilamentMergeDuplicates\Exceptions\MergeException;
use AmjadIqbal\FilamentMergeDuplicates\Matching\DuplicateFinder;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergePlan;
use AmjadIqbal\FilamentMergeDuplicates\Merging\MergeUndoer;
use AmjadIqbal\FilamentMergeDuplicates\Merging\RecordMerger;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use AmjadIqbal\FilamentMergeDuplicates\Support\MergeDefinition;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Comment;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Customer;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\CustomerPolicy;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Group;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Order;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Profile;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->user = $this->makeUser();
    $this->actingAs($this->user);

    $this->keep = $this->makeCustomer(['name' => 'Jane Doe', 'email' => 'jane@x.test', 'phone' => null, 'city' => 'Oslo', 'vip' => false]);
    $this->lose = $this->makeCustomer(['name' => 'Jane  Doe', 'email' => 'JANE@x.test', 'phone' => '555-0101', 'city' => 'Bergen', 'vip' => true, 'meta' => ['source' => 'import']]);

    $this->keepOrder = Order::query()->create(['customer_id' => $this->keep->id, 'number' => 'A-1']);
    $this->loseOrders = collect([
        Order::query()->create(['customer_id' => $this->lose->id, 'number' => 'B-1']),
        Order::query()->create(['customer_id' => $this->lose->id, 'number' => 'B-2']),
    ]);
    $this->trashedOrder = tap(Order::query()->create(['customer_id' => $this->lose->id, 'number' => 'B-3']))->delete();

    $this->keepProfile = Profile::query()->create(['customer_id' => $this->keep->id, 'bio' => 'kept']);
    $this->loseProfile = Profile::query()->create(['customer_id' => $this->lose->id, 'bio' => 'lost']);

    $this->keep->comments()->create(['body' => 'k']);
    $this->lose->comments()->create(['body' => 'l1']);
    $this->lose->comments()->create(['body' => 'l2']);

    $this->shared = Group::query()->create(['name' => 'Shared']);
    $this->only = Group::query()->create(['name' => 'Only loser']);
    $this->keep->groups()->attach($this->shared, ['role' => 'owner']);
    $this->lose->groups()->attach($this->shared, ['role' => 'viewer']);
    $this->lose->groups()->attach($this->only, ['role' => 'editor']);

    $this->tagA = Tag::query()->create(['name' => 'a']);
    $this->tagB = Tag::query()->create(['name' => 'b']);
    $this->keep->tags()->attach($this->tagA);
    $this->lose->tags()->attach([$this->tagA->id, $this->tagB->id]);

    $this->definition = MergeDefinition::for(Customer::class);
});

function snapshot(): array
{
    return [
        'customers' => DB::table('customers')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'orders' => DB::table('orders')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'profiles' => DB::table('profiles')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'comments' => DB::table('comments')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        'customer_group' => DB::table('customer_group')->orderBy('customer_id')->orderBy('group_id')->get()->map(fn ($row) => (array) $row)->all(),
        'taggables' => DB::table('taggables')->orderBy('tag_id')->orderBy('taggable_id')->get()->map(fn ($row) => (array) $row)->all(),
    ];
}

it('finds the two customers as duplicates', function (): void {
    $groups = DuplicateFinder::for($this->definition)->groups();

    expect($groups)->toHaveCount(1)
        ->and($groups->first()->keys)->toBe([$this->keep->id, $this->lose->id])
        ->and(DuplicateFinder::for($this->definition)->duplicatesOf($this->keep)->all())->toBe([$this->lose->id]);
});

it('merges values, moves every relation and soft deletes the loser', function (): void {
    Event::fake([RecordsMerged::class]);

    $plan = MergePlan::make($this->definition, $this->keep, [$this->lose], ['city' => $this->lose->id]);
    $log = RecordMerger::make()->merge($plan, $this->user);

    $keep = $this->keep->fresh();

    // Chosen value, filled blank, kept own value.
    expect($keep->city)->toBe('Bergen')
        ->and($keep->phone)->toBe('555-0101')
        ->and($keep->email)->toBe('jane@x.test')
        ->and($keep->meta)->toBe(['source' => 'import'])
        ->and($keep->vip)->toBeFalse();

    // HasMany, including the loser's soft-deleted order.
    expect(Order::withTrashed()->where('customer_id', $keep->id)->count())->toBe(4);

    // HasOne: the kept record already has one, so the loser's stays put.
    expect($this->loseProfile->fresh()->customer_id)->toBe($this->lose->id);

    // MorphMany.
    expect(Comment::query()->where('commentable_id', $keep->id)->count())->toBe(3);

    // BelongsToMany: the shared link keeps the kept record's pivot, the other one moves.
    expect($keep->groups()->orderBy('name')->get()->map(fn ($group) => [$group->name, $group->pivot->role])->all())
        ->toBe([['Only loser', 'editor'], ['Shared', 'owner']]);

    // MorphToMany.
    expect($keep->tags()->pluck('name')->sort()->values()->all())->toBe(['a', 'b'])
        ->and(DB::table('taggables')->where('taggable_id', $this->lose->id)->count())->toBe(0);

    expect($this->lose->fresh()->trashed())->toBeTrue()
        ->and($log->loser_ids)->toBe([$this->lose->id])
        ->and($log->loser_strategy)->toBe('soft')
        ->and(array_keys($log->survivor_changes))->toEqualCanonicalizing(['city', 'phone', 'meta'])
        ->and($log->mergedBy->is($this->user))->toBeTrue();

    Event::assertDispatched(RecordsMerged::class);
});

it('undoes a merge back to the exact rows it started from', function (): void {
    Event::fake([MergeUndone::class]);

    $before = snapshot();

    $log = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose], ['city' => $this->lose->id]), $this->user);

    expect(snapshot())->not->toBe($before);

    MergeUndoer::make()->undo($log, $this->user);

    $after = snapshot();

    // updated_at of the kept record moves on; everything else is identical.
    $strip = fn (array $snap) => [...$snap, 'customers' => array_map(fn ($row) => array_diff_key($row, ['updated_at' => 1]), $snap['customers'])];

    expect($strip($after))->toBe($strip($before))
        ->and($log->fresh()->isUndone())->toBeTrue()
        ->and($log->fresh()->undoneBy->is($this->user))->toBeTrue();

    Event::assertDispatched(MergeUndone::class);
});

it('keeps values edited after the merge when undoing', function (): void {
    $log = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose], ['city' => $this->lose->id]), $this->user);

    $this->keep->fresh()->update(['city' => 'Tromsø']);

    MergeUndoer::make()->undo($log, $this->user);

    expect($this->keep->fresh()->city)->toBe('Tromsø')
        ->and($this->keep->fresh()->phone)->toBeNull();
});

it('hard deletes losers when configured, and undo re-inserts them', function (): void {
    config()->set('merge-duplicates.losers', 'force_delete');

    $log = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);

    expect(Customer::withTrashed()->find($this->lose->id))->toBeNull()
        ->and($log->loser_strategy)->toBe('hard');

    MergeUndoer::make()->undo($log, $this->user);

    expect(Customer::query()->find($this->lose->id)?->email)->toBe('JANE@x.test');
});

it('refuses to undo while a later merge touched the kept record', function (): void {
    $third = $this->makeCustomer(['name' => 'Jane Doe', 'email' => 'other@x.test']);

    $first = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);
    RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep->fresh(), [$third]), $this->user);

    expect(MergeUndoer::make()->canUndo($first->fresh()))->toBeFalse();

    MergeUndoer::make()->undo($first, $this->user);
})->throws(MergeException::class);

it('refuses a second undo', function (): void {
    $log = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);
    MergeUndoer::make()->undo($log, $this->user);
    MergeUndoer::make()->undo($log, $this->user);
})->throws(MergeException::class);

it('checks the policy and rolls back nothing on refusal', function (): void {
    CustomerPolicy::$canDelete = false;
    $before = snapshot();

    try {
        RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);
        $this->fail('Expected the merge to be refused.');
    } catch (MergeException) {
    }

    expect(snapshot())->toBe($before)
        ->and(MergeLog::query()->count())->toBe(0);
});

it('requires merge() on the policy when it exists', function (): void {
    CustomerPolicy::$canMerge = false;

    RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);
})->throws(MergeException::class);

it('rolls the whole merge back when a listener throws', function (): void {
    $before = snapshot();

    Event::listen(RecordsMerging::class, function (): void {
        throw new RuntimeException('stop');
    });

    expect(fn () => RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user))
        ->toThrow(RuntimeException::class);

    expect(snapshot())->toBe($before);
});

it('refuses to merge a record someone already deleted', function (): void {
    $plan = MergePlan::make($this->definition, $this->keep, [$this->lose]);
    $this->lose->delete();

    RecordMerger::make()->merge($plan, $this->user);
})->throws(MergeException::class);

it('validates the plan', function (): void {
    expect(fn () => MergePlan::make($this->definition, $this->keep, []))->toThrow(MergeException::class)
        ->and(fn () => MergePlan::make($this->definition, $this->keep, [$this->keep]))->toThrow(MergeException::class)
        ->and(fn () => MergePlan::make($this->definition, $this->keep, [$this->lose], ['city' => 999]))->toThrow(MergeException::class);

    config()->set('merge-duplicates.max_records_per_merge', 2);
    $third = $this->makeCustomer();

    expect(fn () => MergePlan::make($this->definition, $this->keep, [$this->lose, $third]))->toThrow(MergeException::class);
});

it('prunes old logs only when configured', function (): void {
    $log = RecordMerger::make()->merge(MergePlan::make($this->definition, $this->keep, [$this->lose]), $this->user);
    $log->forceFill(['merged_at' => now()->subDays(40)])->save();

    expect((new MergeLog)->prunable()->count())->toBe(0);

    config()->set('merge-duplicates.log.prune_after_days', 30);

    expect((new MergeLog)->prunable()->count())->toBe(1);
});
