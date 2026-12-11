<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Actions;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\User\Actions\SendEmailVerification;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function(): void {
    config(['igniter-auth.timeboxDuration' => 0]);
    RateLimiter::clear('igniter.user.verify-email:'.hash('sha256', 'owner@example.com'));
    RateLimiter::clear('igniter.user.verify-email-ip:127.0.0.1');
    Mail::fake();
});

it('sends a new verification link to an unverified customer', function(): void {
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null, 'status' => true]);
    $links = [];

    (new SendEmailVerification)->handle('Owner@Example.com ', function(string $code) use (&$links): string {
        return $links[] = 'https://example.test/activate?code='.$code;
    }, '127.0.0.1');

    $customer = $customer->fresh();
    expect($links)->toHaveCount(1)
        ->and(hash('sha256', str($links[0])->after('code=')->toString()))->toBe($customer->activation_code)
        ->and($customer->email_verification_sent_at)->not->toBeNull();
});

it('does not send a link to a verified, disabled or unknown customer', function(array $attributes): void {
    if ($attributes !== []) {
        Customer::factory()->create(array_merge(['email' => 'owner@example.com'], $attributes));
    }

    $called = false;
    (new SendEmailVerification)->handle('owner@example.com', function(string $code) use (&$called): string {
        $called = true;

        return $code;
    }, '127.0.0.1');

    expect($called)->toBeFalse();
})->with([
    'verified' => [['email_verified_at' => now(), 'status' => true]],
    'disabled' => [['email_verified_at' => null, 'status' => false]],
    'unknown' => [[]],
]);

it('allows one resend per minute for the same email address', function(): void {
    Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null, 'status' => true]);
    $action = new SendEmailVerification;

    $action->handle('owner@example.com', fn(string $code): string => $code, '127.0.0.1');

    expect(fn() => $action->handle('owner@example.com', fn(string $code): string => $code, '127.0.0.2'))
        ->toThrow(ApplicationException::class, lang('igniter.user::default.login.alert_verification_throttled'));

    $this->travel(SendEmailVerification::EMAIL_DECAY_SECONDS + 1)->seconds();

    $action->handle('owner@example.com', fn(string $code): string => $code, '127.0.0.2');
});

it('allows five resends per hour from the same IP address', function(): void {
    $action = new SendEmailVerification;
    $keys = [];

    foreach (range(1, SendEmailVerification::IP_MAX_ATTEMPTS) as $attempt) {
        RateLimiter::clear($keys[] = 'igniter.user.verify-email:'.hash('sha256', "user{$attempt}@example.com"));
        $action->handle("user{$attempt}@example.com", fn(string $code): string => $code, '127.0.0.1');
    }

    expect(fn() => $action->handle('another@example.com', fn(string $code): string => $code, '127.0.0.1'))
        ->toThrow(ApplicationException::class, lang('igniter.user::default.login.alert_verification_throttled'));

    array_map(RateLimiter::clear(...), $keys);
});
