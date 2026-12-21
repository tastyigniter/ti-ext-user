<?php

declare(strict_types=1);

namespace Igniter\User\Models;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Exception\SystemException;
use Igniter\User\Facades\AdminAuth;
use Illuminate\Database\Eloquent\Attributes\Table;

/**
 * UserPreference Model
 *
 * @property int $id
 * @property int $user_id
 * @property string $item
 * @property array $value
 * @method static Builder<static>|UserPreference query()
 * @method static Builder<static>|UserPreference applyItemAndUser(string $item, \Igniter\User\Auth\Models\User $user = null)
 * @mixin Model
 */
#[Table(name: 'admin_user_preferences')]
class UserPreference extends Model
{
    /** A user who owns the preferences */
    public ?User $userContext = null;

    /** Request attribute holding the preferences read during this request, by user and item. */
    protected const string CACHE_ATTRIBUTE = 'igniter.user.preferences';

    public static function onUser($user = null): self
    {
        $self = new self;
        $self->userContext = $user ?: $self->resolveUser();

        return $self;
    }

    public static function findRecord($item, $user = null)
    {
        return static::query()->applyItemAndUser($item, $user)->first();
    }

    public function resolveUser()
    {
        $user = AdminAuth::getUser();
        if (!$user) {
            throw new SystemException(lang('igniter::admin.alert_user_not_logged'));
        }

        return $user;
    }

    public function get($item, $default = null)
    {
        if (!($user = $this->userContext) instanceof User) {
            return $default;
        }

        $cacheKey = $this->getCacheKey($item, $user);
        $cache = request()->attributes->get(self::CACHE_ATTRIBUTE, []);

        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        $record = static::findRecord($item, $user);
        $value = $record ? $record->value : $default;
        $this->putInCache($cacheKey, $value);

        return $value;
    }

    public function set($item, $value): bool
    {
        if (!($user = $this->userContext) instanceof User) {
            return false;
        }

        $record = static::findRecord($item, $user);
        if (!$record) {
            $record = new self;
            $record->item = $item;
            $record->user_id = $user->user_id;
        }

        $record->value = $value;
        $record->save();

        $this->putInCache($this->getCacheKey($item, $user), $value);

        return true;
    }

    public function reset($item): bool
    {
        if (!($user = $this->userContext) instanceof User) {
            return false;
        }

        $record = static::findRecord($item, $user);
        if (!$record) {
            return false;
        }

        $record->delete();

        $cache = request()->attributes->get(self::CACHE_ATTRIBUTE, []);
        unset($cache[$this->getCacheKey($item, $user)]);
        request()->attributes->set(self::CACHE_ATTRIBUTE, $cache);

        return true;
    }

    public function scopeApplyItemAndUser($query, $item, $user = null)
    {
        return $query->where('item', $item)
            ->when($user, fn($query) => $query->where('user_id', $user->user_id));
    }

    /**
     * Remember a preference for the rest of this request. Kept on the request: in long-running
     * workers such as Octane a preference kept longer would miss changes saved by another worker.
     */
    protected function putInCache(string $cacheKey, mixed $value): void
    {
        $cache = request()->attributes->get(self::CACHE_ATTRIBUTE, []);
        $cache[$cacheKey] = $value;
        request()->attributes->set(self::CACHE_ATTRIBUTE, $cache);
    }

    /**
     * Builds a cache key for the preferences record.
     */
    protected function getCacheKey(string $item, $user): string
    {
        return $user->user_id.'-'.$item;
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'value' => 'json',
        ];
    }
}
