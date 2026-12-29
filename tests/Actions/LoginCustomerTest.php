<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Actions;

use Igniter\Flame\Exception\FlashException;
use Igniter\User\Actions\LoginCustomer;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;

it('fires beforeAuthenticate event with correct parameters', function(): void {
    Event::fake();
    $credentials = ['email' => 'user@example.com', 'password' => 'password'];
    Auth::shouldReceive('check')->andReturnFalse();
    Auth::shouldReceive('attempt')->andReturnTrue();
    Session::shouldReceive('regenerate')->once();

    $loginUser = new LoginCustomer($credentials);
    $loginUser->handle();

    Event::assertDispatched('igniter.user.beforeAuthenticate', fn($eventName, $eventPayload): bool => $eventPayload[0] === $loginUser && $eventPayload[1] === $credentials);

    Event::assertDispatched('igniter.user.login', fn($eventName, $eventPayload): bool => $eventPayload[0] === $loginUser);
});

it('throws FlashException when authentication fails', function(): void {
    $credentials = ['email' => 'user@example.com', 'password' => 'wrongpassword'];
    Auth::shouldReceive('check')->andReturnFalse();
    Auth::shouldReceive('attempt')->andReturn(false);

    expect(fn() => (new LoginCustomer($credentials))->handle())->toThrow(FlashException::class);
});

function attemptLogin(string $email, string $password, string $ipAddress = '127.0.0.1'): string
{
    request()->server->set('REMOTE_ADDR', $ipAddress);

    try {
        (new LoginCustomer(['email' => $email, 'password' => $password]))->handle();
    } catch (FlashException $ex) {
        return $ex->getMessage();
    }

    Auth::logout();

    return 'signed in';
}

describe('sign-in limit', function(): void {
    beforeEach(function(): void {
        config(['igniter-auth.timeboxDuration' => 0]);
        $this->freezeTime();
        $this->invalid = lang('igniter.user::default.login.alert_invalid_login');
        $this->throttled = lang('igniter.user::default.login.alert_login_throttled', ['seconds' => 60]);
        Customer::factory()->create(['email' => 'owner@example.com', 'password' => 'right-password', 'status' => true, 'is_activated' => true, 'email_verified_at' => now()]);
    });

    it('refuses even the right password after five wrong ones, until a minute has passed', function(): void {
        foreach (range(1, LoginCustomer::EMAIL_MAX_ATTEMPTS) as $ignored) {
            expect(attemptLogin('owner@example.com', 'wrong-password'))->toBe($this->invalid);
        }

        expect(attemptLogin('owner@example.com', 'right-password'))->toBe($this->throttled)
            ->and($this->throttled)->toContain('60');

        $this->travel(LoginCustomer::DECAY_SECONDS + 1)->seconds();

        expect(attemptLogin('owner@example.com', 'right-password'))->toBe('signed in');
    });

    it('counts different spellings of the same email address together', function(): void {
        foreach (['owner@example.com', 'OWNER@example.com', ' owner@example.com ', 'Owner@Example.com', 'ówner@example.com'] as $email) {
            attemptLogin($email, 'wrong-password');
        }

        expect(attemptLogin('owner@example.com', 'wrong-password'))->toBe($this->throttled);
    });

    it('does not lock the customer out from another IP address', function(): void {
        foreach (range(1, LoginCustomer::EMAIL_MAX_ATTEMPTS + 1) as $ignored) {
            attemptLogin('owner@example.com', 'wrong-password', '10.0.0.1');
        }

        expect(attemptLogin('owner@example.com', 'right-password', '10.0.0.2'))->toBe('signed in');
    });

    it('starts the count again after signing in', function(): void {
        foreach (range(1, 2) as $ignored) {
            foreach (range(1, LoginCustomer::EMAIL_MAX_ATTEMPTS - 1) as $attempt) {
                expect(attemptLogin('owner@example.com', 'wrong-password'))->toBe($this->invalid);
            }

            expect(attemptLogin('owner@example.com', 'right-password'))->toBe('signed in');
        }
    });

    it('limits wrong passwords for many email addresses from one IP address', function(): void {
        foreach (range(1, LoginCustomer::IP_MAX_ATTEMPTS) as $attempt) {
            expect(attemptLogin("user{$attempt}@example.com", 'wrong-password'))->toBe($this->invalid);
        }

        expect(attemptLogin('owner@example.com', 'right-password'))->toBe($this->throttled)
            ->and(attemptLogin('owner@example.com', 'right-password', '10.0.0.2'))->toBe('signed in');
    });

    it('does not count successful sign-ins towards the IP address limit', function(): void {
        foreach (range(1, LoginCustomer::IP_MAX_ATTEMPTS + 1) as $ignored) {
            expect(attemptLogin('owner@example.com', 'right-password'))->toBe('signed in');
        }
    });

    it('counts an attempt before checking the password, so parallel requests cannot pass the limit', function(): void {
        $countedBefore = null;
        Auth::shouldReceive('check')->andReturnFalse();
        Auth::shouldReceive('attempt')->once()->andReturnUsing(function() use (&$countedBefore): bool {
            $countedBefore = RateLimiter::attempts('igniter.user.login-ip:127.0.0.1');

            return false;
        });

        attemptLogin('owner@example.com', 'wrong-password');

        expect($countedBefore)->toBe(1);
    });
});
