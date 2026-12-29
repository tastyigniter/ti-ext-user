<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Jobs;

use Igniter\Cart\Models\Order;
use Igniter\System\Models\Settings;
use Igniter\User\Jobs\AllocateAssignable;
use Igniter\User\Models\AssignableLog;
use Igniter\User\Models\User;
use Igniter\User\Models\UserGroup;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Queue;
use Mockery;
use stdClass;

it('allocates assignable successfully when assignee is available', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $userGroup = Mockery::mock(UserGroup::class)->makePartial();
    $assignee = Mockery::mock(User::class)->makePartial();
    $assignable = Mockery::mock(Order::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn($assignable);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->andReturn($userGroup);
    $userGroup->shouldReceive('findAvailableAssignee')->andReturn($assignee);
    $assignableLog->assignable->shouldReceive('assignTo')->with($assignee)->once();

    (new AllocateAssignable($assignableLog))->handle();
});

it('does not allocate when assignee_id is already set', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturn(1);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->never();

    (new AllocateAssignable($assignableLog))->handle();
});

it('does not allocate when assignable does not use Assignable trait', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturnNull();
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn(new stdClass);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->never();

    (new AllocateAssignable($assignableLog))->handle();
});

it('does not allocate when assignee_group is not an instance of UserGroup', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignable = Mockery::mock(Order::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturnNull();
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn($assignable);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->andReturnNull()->once();

    (new AllocateAssignable($assignableLog))->handle();
});

it('retries allocation when no assignee is available and not last attempt', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignable = Mockery::mock(Order::class)->makePartial();
    $userGroup = Mockery::mock(UserGroup::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturnNull();
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn($assignable);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->andReturn($userGroup);
    $userGroup->shouldReceive('findAvailableAssignee')->andReturn(null);

    $job = Mockery::mock(AllocateAssignable::class, [$assignableLog])->makePartial();
    $job->shouldReceive('attempts')->andReturn(1);
    $job->shouldReceive('release')->with(10)->once();

    $job->handle();
});

it('deletes job when no assignee is available and last attempt', function(): void {
    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignable = Mockery::mock(Order::class)->makePartial();
    $userGroup = Mockery::mock(UserGroup::class)->makePartial();
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturnNull();
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn($assignable);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->andReturn($userGroup);
    $userGroup->shouldReceive('findAvailableAssignee')->andReturn(null);

    $job = Mockery::mock(AllocateAssignable::class, [$assignableLog])->makePartial();
    $job->shouldReceive('attempts')->andReturn(3);
    $job->shouldReceive('delete')->once();

    $job->handle();
});

function allocatorJob(int $attempt, ?int $assigneeId = null): AllocateAssignable
{
    $userGroup = Mockery::mock(UserGroup::class)->makePartial();
    $userGroup->shouldReceive('findAvailableAssignee')->andReturn(null);

    $assignableLog = Mockery::mock(AssignableLog::class)->makePartial();
    $assignableLog->shouldReceive('getKey')->andReturn(5);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_id')->andReturn($assigneeId);
    $assignableLog->shouldReceive('extendableGet')->with('assignable')->andReturn(Mockery::mock(Order::class)->makePartial());
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group_id')->andReturn(null);
    $assignableLog->shouldReceive('extendableGet')->with('assignee_group')->andReturn($userGroup);

    $job = Mockery::mock(AllocateAssignable::class, [$assignableLog])->makePartial();
    $job->shouldReceive('attempts')->andReturn($attempt);

    return $job;
}

it('keeps its slot while it waits for another attempt', function(): void {
    Settings::set('allocator_slots', [], 'prefs');

    allocatorJob(attempt: 1)->handle();

    expect(Settings::get('allocator_slots', null, 'prefs'))->toHaveKey(5);
});

it('frees its slot when no assignee is available on the last attempt', function(): void {
    Settings::set('allocator_slots', [4 => now()->getTimestamp()], 'prefs');

    allocatorJob(attempt: 3)->handle();

    expect(Settings::get('allocator_slots', null, 'prefs'))->toHaveKey(4)->not->toHaveKey(5);
});

it('frees its slot when someone was assigned between attempts', function(): void {
    Settings::set('allocator_slots', [5 => now()->getTimestamp()], 'prefs');

    allocatorJob(attempt: 2, assigneeId: 1)->handle();

    expect(Settings::get('allocator_slots', null, 'prefs'))->not->toHaveKey(5);
});

it('frees its slot when the queue gives up on it', function(): void {
    Settings::set('allocator_slots', [5 => now()->getTimestamp()], 'prefs');

    allocatorJob(attempt: 1)->failed();

    expect(Settings::get('allocator_slots', null, 'prefs'))->not->toHaveKey(5);
});

function waitingOrderLog(): AssignableLog
{
    $group = UserGroup::factory()->create(['auto_assign' => 1, 'auto_assign_mode' => UserGroup::AUTO_ASSIGN_ROUND_ROBIN]);
    $group->users()->attach(User::factory()->create(['status' => 1])->getKey());

    return Order::factory()->create()->assignToGroup($group);
}

it('assigns the order to someone in the group', function(): void {
    $log = waitingOrderLog();

    (new AllocateAssignable($log))->handle();

    expect($log->assignable()->first()->assignee_id)->toBe($log->assignee_group->users()->first()->getKey())
        ->and(Settings::get('allocator_slots', null, 'prefs'))->not->toHaveKey($log->getKey());
});

it('does not assign an order again', function(): void {
    $log = waitingOrderLog();
    $log->assignable->assignTo($other = User::factory()->create());

    (new AllocateAssignable($log))->handle();

    expect($log->assignable()->first()->assignee_id)->toBe($other->getKey());
});

it('does not assign an order that was moved to another group', function(): void {
    $log = waitingOrderLog();
    $log->assignable->assignToGroup($otherGroup = UserGroup::factory()->create());

    (new AllocateAssignable($log))->handle();

    expect($log->assignable()->first()->assignee_id)->toBeNull()
        ->and($log->assignable()->first()->assignee_group_id)->toBe($otherGroup->getKey());
});

it('queues one job per order until the job is done', function(): void {
    Queue::fake();
    $log = waitingOrderLog();
    $otherLog = waitingOrderLog();

    AllocateAssignable::dispatch($log);
    AllocateAssignable::dispatch($log);
    AllocateAssignable::dispatch($otherLog);

    Queue::assertPushed(AllocateAssignable::class, 2);
});

it('leaves the next attempt to the allocator on the sync queue', function(): void {
    Settings::set('allocator_slots', [], 'prefs');
    $job = allocatorJob(attempt: 1);
    $job->job = new SyncJob(app(), '{}', 'sync', 'sync');

    $job->handle();

    expect(Settings::get('allocator_slots', null, 'prefs'))->not->toHaveKey(5);
});
