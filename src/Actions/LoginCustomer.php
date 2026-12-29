<?php

declare(strict_types=1);

namespace Igniter\User\Actions;

use Igniter\Flame\Exception\FlashException;
use Igniter\User\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class LoginCustomer
{
    /** Attempts allowed for one email address from one IP address */
    public const int EMAIL_MAX_ATTEMPTS = 5;

    /** Attempts allowed from one IP address, whatever the email address */
    public const int IP_MAX_ATTEMPTS = 20;

    public const int DECAY_SECONDS = 60;

    public function __construct(public array $credentials, public bool $remember = true) {}

    public function handle(): void
    {
        Event::dispatch('igniter.user.beforeAuthenticate', [$this, $this->credentials]);

        if (!Auth::check()) {
            $this->attempt();
        }

        Session::regenerate();

        Event::dispatch('igniter.user.login', [$this], true);
    }

    protected function attempt(): void
    {
        $ipAddress = (string)request()->ip();
        $email = Str::lower(Str::transliterate(trim((string)($this->credentials['email'] ?? ''))));
        $emailKey = 'igniter.user.login:'.hash('sha256', $email.'|'.$ipAddress);
        $ipKey = 'igniter.user.login-ip:'.$ipAddress;

        // Count the attempt before checking the password, so requests sent at the same time cannot pass the limit
        $this->countAttempt($ipKey, static::IP_MAX_ATTEMPTS);
        $this->countAttempt($emailKey, static::EMAIL_MAX_ATTEMPTS);

        if (!Auth::attempt($this->credentials, $this->remember)) {
            throw new FlashException(lang('igniter.user::default.login.alert_invalid_login'));
        }

        RateLimiter::clear($emailKey);
        RateLimiter::decrement($ipKey, static::DECAY_SECONDS);
    }

    protected function countAttempt(string $key, int $maxAttempts): void
    {
        if (RateLimiter::increment($key, static::DECAY_SECONDS) > $maxAttempts) {
            throw new FlashException(lang('igniter.user::default.login.alert_login_throttled', [
                'seconds' => max(1, RateLimiter::availableIn($key)),
            ]));
        }
    }
}
