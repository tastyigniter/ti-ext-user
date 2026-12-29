<?php

declare(strict_types=1);

namespace Igniter\User\Jobs;

use Exception;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\SystemException;
use Igniter\Reservation\Models\Reservation;
use Igniter\User\Console\Commands\AllocatorCommand;
use Igniter\User\Models\AssignableLog;
use Igniter\User\Models\Concerns\Assignable;
use Igniter\User\Models\UserGroup;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;

class AllocateAssignable implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * @var AssignableLog
     */
    public $assignableLog;

    /**
     * @var int
     */
    public $tries = 3;

    /**
     * Seconds after which another job may be queued for the same order or reservation, in case this one is lost.
     */
    public int $uniqueFor = 3600;

    public function __construct(AssignableLog $assignableLog)
    {
        $this->assignableLog = $assignableLog->withoutRelations();
    }

    /**
     * The allocator runs every minute, so an order that is still waiting would be queued again each time.
     */
    public function uniqueId(): string
    {
        return $this->assignableLog->assignable_type.'-'.$this->assignableLog->assignable_id;
    }

    public function handle(): void
    {
        try {
            $this->allocate();
        } catch (Exception) {
            // The sync queue cannot retry: the next run of the allocator does
            if ($this->attempts() < $this->tries && !$this->job instanceof SyncJob) {
                $this->release($this->waitInSecondsAfterAttempt($this->attempts()));

                return;
            }

            $this->delete();
        }

        AllocatorCommand::removeSlot($this->assignableLog->getKey());
    }

    /**
     * Frees the slot when the queue gives up on the job, for example after a timeout.
     */
    public function failed(): void
    {
        AllocatorCommand::removeSlot($this->assignableLog->getKey());
    }

    protected function allocate(): void
    {
        if ($this->assignableLog->assignee_id) {
            return;
        }

        if ((!$this->assignableLog->assignable instanceof Order && !$this->assignableLog->assignable instanceof Reservation)
            || !in_array(Assignable::class, class_uses_recursive($this->assignableLog->assignable::class))
        ) {
            return;
        }

        // Assigned, or moved to another group, since this was queued
        if ($this->assignableLog->assignable->assignee_id
            || $this->assignableLog->assignable->assignee_group_id !== $this->assignableLog->assignee_group_id
        ) {
            return;
        }

        if (!$this->assignableLog->assignee_group instanceof UserGroup) {
            return;
        }

        AllocatorCommand::addSlot($this->assignableLog->getKey());

        if (!$assignee = $this->assignableLog->assignee_group->findAvailableAssignee()) {
            throw new SystemException(lang('igniter.user::default.user_groups.alert_no_available_assignee'));
        }

        $this->assignableLog->assignable->assignTo($assignee);
    }

    protected function waitInSecondsAfterAttempt(int $attempt): int
    {
        return $attempt >= 3 ? 1000 : 10 ** $attempt;
    }
}
