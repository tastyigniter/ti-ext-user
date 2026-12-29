<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Console\Commands;

use Igniter\Cart\Models\Order;
use Igniter\System\Models\Settings;
use Igniter\User\Console\Commands\AllocatorCommand;
use Igniter\User\Jobs\AllocateAssignable;
use Igniter\User\Models\AssignableLog;
use Igniter\User\Models\UserGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

function createUnassignedLog(): AssignableLog
{
    $group = UserGroup::create([
        'user_group_name' => 'Kitchen',
        'auto_assign' => 1,
        'auto_assign_mode' => UserGroup::AUTO_ASSIGN_ROUND_ROBIN,
        'auto_assign_limit' => 20,
        'auto_assign_availability' => 1,
    ]);

    return Order::factory()->create()->assignToGroup($group);
}

it('does not dispatch jobs when no available slots', function(): void {
    Queue::fake();
    createUnassignedLog();
    Settings::set('allocator_slots', [1000001 => now()->getTimestamp(), 1000002 => now()->getTimestamp()], 'prefs');
    Settings::set('allocator_slot_size', 2, 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertNotPushed(AllocateAssignable::class);
});

it('dispatches jobs when there are available slots', function(): void {
    Queue::fake();
    createUnassignedLog();
    Settings::set('allocator_slots', [1000001 => now()->getTimestamp(), 1000002 => now()->getTimestamp()], 'prefs');
    Settings::set('allocator_slot_size', 10, 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertPushed(AllocateAssignable::class, 1);
});

it('dispatches jobs again once abandoned slots have expired', function(array $slots): void {
    Queue::fake();
    createUnassignedLog();
    Settings::set('allocator_slots', $slots, 'prefs');
    Settings::set('allocator_slot_size', 2, 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertPushed(AllocateAssignable::class, 1);
})->with([
    'taken over an hour ago' => fn(): array => [1 => now()->subMinutes(61)->getTimestamp(), 2 => now()->subMinutes(61)->getTimestamp()],
    'left behind by an earlier version' => fn(): array => [1 => true, 2 => true],
]);

it('adds a single slot', function(): void {
    Settings::set('allocator_slots', [], 'prefs');

    AllocatorCommand::addSlot('slot1');

    $slots = Settings::get('allocator_slots', null, 'prefs');
    expect($slots)->toHaveKey('slot1');
});

it('adds multiple slots', function(): void {
    Settings::set('allocator_slots', [], 'prefs');

    AllocatorCommand::addSlot(['slot1', 'slot2']);

    $slots = Settings::get('allocator_slots', null, 'prefs');
    expect($slots)->toHaveKeys(['slot1', 'slot2']);
});

it('removes a slot', function(): void {
    Settings::set('allocator_slots', ['slot1' => now()->getTimestamp(), 'slot2' => now()->getTimestamp()], 'prefs');

    AllocatorCommand::removeSlot('slot1');

    $slots = Settings::get('allocator_slots', null, 'prefs');
    expect($slots)->not->toHaveKey('slot1')
        ->and($slots)->toHaveKey('slot2');
});

it('leaves out orders that no longer wait for the group', function(callable $change): void {
    Queue::fake();
    $change(createUnassignedLog()->assignable);
    Settings::set('allocator_slots', [], 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertNotPushed(AllocateAssignable::class);
})->with([
    'moved to another group' => fn(Order $order) => $order->assignToGroup(UserGroup::factory()->create(['auto_assign' => 0])),
    'assigned by a query' => fn(Order $order) => Order::query()->whereKey($order->getKey())->update(['assignee_id' => 1]),
    'deleted' => fn(Order $order) => Order::query()->whereKey($order->getKey())->delete(),
]);

it('leaves out orders whose job is still trying', function(): void {
    Queue::fake();
    $trying = createUnassignedLog();
    $waiting = createUnassignedLog();
    Settings::set('allocator_slots', [$trying->getKey() => now()->getTimestamp()], 'prefs');
    Settings::set('allocator_slot_size', 2, 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertPushed(AllocateAssignable::class, 1);
    Queue::assertPushed(fn(AllocateAssignable $job): bool => $job->assignableLog->is($waiting));
});

it('keeps the slots another worker has taken since this one read them', function(): void {
    Settings::set('allocator_slots', [], 'prefs');
    Settings::get('allocator_slots', null, 'prefs');

    DB::table('settings')->where(['sort' => 'prefs', 'item' => 'allocator_slots'])
        ->update(['value' => json_encode([7 => now()->getTimestamp()])]);

    AllocatorCommand::addSlot(8);

    expect(Settings::get('allocator_slots', null, 'prefs'))->toHaveKeys([7, 8]);
});
