<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Console\Commands;

use Igniter\System\Models\Settings;
use Igniter\User\Console\Commands\AllocatorCommand;
use Igniter\User\Jobs\AllocateAssignable;
use Igniter\User\Models\AssignableLog;
use Igniter\User\Models\UserGroup;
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

    $log = new AssignableLog;
    $log->forceFill([
        'assignable_type' => 'orders',
        'assignable_id' => 1,
        'assignee_group_id' => $group->getKey(),
        'status_id' => 1,
    ])->save();

    return $log;
}

it('does not dispatch jobs when no available slots', function(): void {
    Queue::fake();
    createUnassignedLog();
    Settings::set('allocator_slots', [1 => now()->getTimestamp(), 2 => now()->getTimestamp()], 'prefs');
    Settings::set('allocator_slot_size', 2, 'prefs');

    (new AllocatorCommand)->handle();

    Queue::assertNothingPushed();
});

it('dispatches jobs when there are available slots', function(): void {
    Queue::fake();
    createUnassignedLog();
    Settings::set('allocator_slots', [1 => now()->getTimestamp(), 2 => now()->getTimestamp()], 'prefs');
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
