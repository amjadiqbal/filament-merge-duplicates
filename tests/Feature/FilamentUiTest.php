<?php

declare(strict_types=1);

use AmjadIqbal\FilamentMergeDuplicates\Actions\UndoMergeAction;
use AmjadIqbal\FilamentMergeDuplicates\Models\MergeLog;
use AmjadIqbal\FilamentMergeDuplicates\Resources\MergeLogResource\Pages\ListMergeLogs;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Customer;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\CustomerDuplicates;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\CustomerPolicy;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\CustomerResource;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\EditCustomer;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\ListCustomers;
use AmjadIqbal\FilamentMergeDuplicates\Tests\Fixtures\Order;
use Filament\Facades\Filament;

use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->actingAs($this->makeUser());
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->a = $this->makeCustomer(['name' => 'Acme Ltd', 'email' => 'ops@acme.test', 'city' => 'Oslo', 'phone' => null]);
    $this->b = $this->makeCustomer(['name' => 'ACME Limited', 'email' => 'OPS@acme.test', 'city' => 'Bergen', 'phone' => '+47 22 11']);
    $this->c = $this->makeCustomer(['name' => 'Northwind', 'email' => 'hi@northwind.test']);

    Order::query()->create(['customer_id' => $this->b->id, 'number' => 'B-1']);
});

it('merges ticked rows into the chosen record', function (): void {
    livewire(ListCustomers::class)
        ->mountTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id])
        ->assertSee('Acme Ltd')
        ->assertSee('ACME Limited')
        ->assertSee('Bergen')
        ->setTableBulkActionData([
            'merge' => [
                'survivor' => (string) $this->b->id,
                'sources' => ['city' => (string) $this->a->id, 'name' => (string) $this->a->id],
            ],
        ])
        ->callMountedTableBulkAction()
        ->assertHasNoTableBulkActionErrors()
        ->assertNotified('Records merged');

    $kept = $this->b->fresh();

    expect($kept->name)->toBe('Acme Ltd')
        ->and($kept->city)->toBe('Oslo')
        ->and($kept->phone)->toBe('+47 22 11')
        ->and($this->a->fresh()->trashed())->toBeTrue()
        ->and(MergeLog::query()->sole()->survivor_id)->toBe((string) $this->b->id);
});

it('fills sensible defaults: the fuller record is kept and blanks come from the other', function (): void {
    $component = livewire(ListCustomers::class)
        ->mountTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id]);

    $data = $component->instance()->mountedActions[0]['data']['merge'] ?? null;

    expect($data['survivor'])->toBe((string) $this->b->id)
        ->and($data['sources']['city'])->toBe((string) $this->b->id);
});

it('stops when fewer than two records are ticked', function (): void {
    livewire(ListCustomers::class)
        ->mountTableBulkAction('mergeDuplicates', [$this->a->id])
        ->assertNotified('Pick at least two records to merge.');

    expect(MergeLog::query()->count())->toBe(0);
});

it('suggests duplicates in the record action and merges them', function (): void {
    $component = livewire(ListCustomers::class)
        ->mountTableAction('mergeDuplicatesInto', $this->a);

    expect($component->instance()->mountedActions[0]['data']['others'] ?? null)->toBe([(string) $this->b->id]);

    $component
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($this->b->fresh()->trashed())->toBeTrue()
        ->and(Order::query()->sole()->customer_id)->toBe($this->a->id)
        ->and($this->a->fresh()->phone)->toBe('+47 22 11');
});

it('shows a clear error when the policy refuses', function (): void {
    CustomerPolicy::$canDelete = false;

    livewire(ListCustomers::class)
        ->selectTableRecords([$this->a->id, $this->b->id])
        ->callTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id])
        ->assertNotified('Merge failed');

    expect(Customer::query()->count())->toBe(3);
});

it('lists duplicate groups on the duplicates page and merges one', function (): void {
    $component = livewire(CustomerDuplicates::class)
        ->assertSuccessful()
        ->assertSee('Acme Ltd')
        ->assertSee('ACME Limited')
        ->assertDontSee('Northwind')
        ->assertSee('Same email');

    $groupId = $component->instance()->getTableRecords()->getCollection()->keys()->first();

    $component->callTableAction('review', $groupId)
        ->assertHasNoTableActionErrors()
        ->assertNotified('Records merged');

    expect(Customer::query()->count())->toBe(2);

    livewire(CustomerDuplicates::class)->assertSee('No duplicates found');
});

it('undoes a merge from the merge log', function (): void {
    livewire(ListCustomers::class)
        ->callTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id]);

    $log = MergeLog::query()->sole();

    livewire(ListMergeLogs::class)
        ->assertCanSeeTableRecords([$log])
        ->callTableAction(UndoMergeAction::getDefaultName(), $log)
        ->assertNotified('Merge undone');

    expect(Customer::query()->count())->toBe(3)
        ->and(Order::query()->sole()->customer_id)->toBe($this->b->id)
        ->and($log->fresh()->isUndone())->toBeTrue();

    livewire(ListMergeLogs::class)->assertTableActionHidden(UndoMergeAction::getDefaultName(), $log);
});

it('serves the cached scan until a merge makes it stale', function (): void {
    config()->set('merge-duplicates.scan.cache_seconds', 300);

    livewire(CustomerDuplicates::class)->assertSee('ACME Limited');

    // A merge from another screen clears the cached scan.
    livewire(ListCustomers::class)->callTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id]);

    livewire(CustomerDuplicates::class)->assertSee('No duplicates found');
});

it('keeps working from a cache that refuses to unserialize objects', function (): void {
    // Laravel 13 ships with cache.serializable_classes = false.
    config()->set('cache.default', 'array');
    config()->set('cache.stores.array.serialize', true);
    config()->set('cache.serializable_classes', false);
    app('cache')->forgetDriver('array');
    config()->set('merge-duplicates.scan.cache_seconds', 300);

    livewire(CustomerDuplicates::class)->assertSee('ACME Limited');

    // The second request reads the scan back from the cache.
    $component = livewire(CustomerDuplicates::class)->assertSee('ACME Limited');
    $groupId = $component->instance()->getTableRecords()->getCollection()->keys()->first();

    $component->callTableAction('review', $groupId)->assertNotified('Records merged');

    expect(Customer::query()->count())->toBe(2);
});

it('shows merge details with translated labels', function (): void {
    livewire(ListCustomers::class)
        ->callTableBulkAction('mergeDuplicates', [$this->a->id, $this->b->id]);

    $html = view('merge-duplicates::log-details', ['log' => MergeLog::query()->sole()])->render();

    expect($html)->toContain('Related records moved')
        ->not->toContain('merge-duplicates::')
        ->and(__('merge-duplicates::merge-duplicates.log.details.close'))->toBe('Close');
});

it('reloads the edit form after merging, so saving cannot undo the merge', function (): void {
    // $this->a has no phone; $this->b's phone fills it.
    $component = livewire(EditCustomer::class, ['record' => $this->a->getKey()])
        ->assertSchemaStateSet(['phone' => null]);

    $component->callAction('mergeDuplicatesInto', [
        'others' => [$this->b->getKey()],
        'merge' => ['survivor' => $this->a->getKey(), 'sources' => ['phone' => $this->b->getKey()]],
    ])->assertHasNoActionErrors();

    $component->assertSchemaStateSet(['phone' => '+47 22 11'])
        ->call('save');

    expect($this->a->fresh()->phone)->toBe('+47 22 11');
});

it('goes to the kept record when another record was kept from the edit page', function (): void {
    livewire(EditCustomer::class, ['record' => $this->a->getKey()])
        ->callAction('mergeDuplicatesInto', [
            'others' => [$this->b->getKey()],
            'merge' => ['survivor' => $this->b->getKey(), 'sources' => []],
        ])
        ->assertHasNoActionErrors()
        ->assertRedirect(CustomerResource::getUrl('edit', ['record' => $this->b->getKey()]));

    expect(Customer::query()->find($this->a->getKey()))->toBeNull();
});
