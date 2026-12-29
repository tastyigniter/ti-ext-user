<?php

declare(strict_types=1);

namespace Igniter\User\Console\Commands;

use Igniter\System\Models\Settings;
use Igniter\User\Jobs\AllocateAssignable;
use Igniter\User\Models\AssignableLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Description('Allocate assignables to assignees')]
#[Signature('igniter:assignable-allocate')]
class AllocatorCommand extends Command
{
    /**
     * Seconds after which a slot counts as abandoned. Jobs retry for about two minutes, and
     * some never get to free their slot, for example when their log was deleted meanwhile.
     */
    protected const int SLOT_LIFETIME = 3600;

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        if (($availableSlotCount = self::countAvailableSlot()) === 0) {
            return;
        }

        AssignableLog::getUnAssignedQueue($availableSlotCount)
            ->whereKeyNot(array_keys(self::activeSlots()))
            ->lazy()
            ->each(fn($assignableLog) => AllocateAssignable::dispatch($assignableLog));
    }

    public static function addSlot($slot): void
    {
        $taken = array_fill_keys((array)$slot, now()->getTimestamp());

        self::updateSlots(fn(array $slots): array => $taken + $slots);
    }

    public static function removeSlot(mixed $slot): void
    {
        self::updateSlots(fn(array $slots): array => array_diff_key($slots, [$slot => true]));
    }

    /**
     * Queue workers change the slots at the same time, so each change waits for the one before it.
     */
    protected static function updateSlots(callable $callback): void
    {
        Cache::lock('igniter.user.allocator-slots', 10)->block(10, function() use ($callback): void {
            // This worker may have read the slots before another one changed them
            resolve(Settings::class)->resetFieldValues();

            setting()->setPref('allocator_slots', $callback(self::activeSlots()));
        });
    }

    /**
     * Slots without a time were taken by earlier versions, which could leave them behind for good.
     */
    protected static function activeSlots(): array
    {
        $expiresAt = now()->getTimestamp() - self::SLOT_LIFETIME;

        return array_filter(
            (array)params('allocator_slots', []),
            fn(mixed $takenAt): bool => is_int($takenAt) && $takenAt > $expiresAt,
        );
    }

    protected static function countAvailableSlot(): int
    {
        $slotMaxCount = (int)params('allocator_slot_size', 10);
        $slotSize = count(self::activeSlots());

        return ($slotSize < $slotMaxCount)
            ? $slotMaxCount - $slotSize : 0;
    }
}
