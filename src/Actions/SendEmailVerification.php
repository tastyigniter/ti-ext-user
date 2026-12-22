<?php

declare(strict_types=1);

namespace Igniter\User\Actions;

use Closure;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;

/**
 * Sends a new email verification link to an unverified customer.
 */
class SendEmailVerification
{
    public const int EMAIL_MAX_ATTEMPTS = 1;

    public const int EMAIL_DECAY_SECONDS = 60;

    public const int IP_MAX_ATTEMPTS = 5;

    public const int IP_DECAY_SECONDS = 3600;

    /**
     * @param Closure(string): string $linkBuilder Builds the verification link from the code.
     */
    public function handle(string $email, Closure $linkBuilder, ?string $ipAddress = null): void
    {
        $email = strtolower(trim($email));
        $emailKey = 'igniter.user.verify-email:'.hash('sha256', $email);
        $ipKey = 'igniter.user.verify-email-ip:'.($ipAddress ?? (string)request()->ip());

        throw_if(
            RateLimiter::tooManyAttempts($emailKey, static::EMAIL_MAX_ATTEMPTS)
            || RateLimiter::tooManyAttempts($ipKey, static::IP_MAX_ATTEMPTS),
            new ApplicationException(lang('igniter.user::default.login.alert_verification_throttled')),
        );

        RateLimiter::increment($emailKey, static::EMAIL_DECAY_SECONDS);
        RateLimiter::increment($ipKey, static::IP_DECAY_SECONDS);

        (new Timebox)->call(function() use ($email, $linkBuilder): void {
            $customer = Customer::query()->where('email', $email)->first();
            if ($customer instanceof Customer && $customer->isEnabled() && !$customer->hasVerifiedEmail()) {
                $customer->sendEmailVerification($linkBuilder);
            }
        }, microseconds: (int)config('igniter-auth.timeboxDuration', 2_000_000));
    }
}
