<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Actions;

use Igniter\Cart\Models\Order;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Reservation\Models\Reservation;
use Igniter\User\Actions\RegisterCustomer;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Address;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Illuminate\Support\Facades\Event;
use Mockery;

it('registers customer with provided customer group and fires events correctly', function(): void {
    Event::fake();
    $customerGroup = CustomerGroup::factory()->create(['approval' => false]);

    $data = ['email' => 'user@example.com', 'password' => 'password', 'customer_group_id' => $customerGroup->getKey()];
    Auth::shouldReceive('getProvider->register')->with($data, true)->andReturn(Mockery::mock(Customer::class));
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->handle($data);

    expect($result)->toBeInstanceOf(Customer::class);

    Event::assertDispatched('igniter.user.beforeRegister', fn($eventName, $eventPayload): bool => $eventPayload[0] === $data);
    Event::assertDispatched('igniter.user.register', fn($eventName, $eventPayload): bool => $eventPayload[0] === $result && $eventPayload[1] === $data);
});

it('registers customer with default customer group and fires events correctly', function(): void {
    Event::fake();
    $data = ['email' => 'user@example.com', 'password' => 'password', 'customer_group_id' => CustomerGroup::getDefault()->getKey()];
    Auth::shouldReceive('getProvider->register')->with($data, true)->andReturn(Mockery::mock(Customer::class));
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->handle(array_except($data, ['customer_group_id']));

    expect($result)->toBeInstanceOf(Customer::class);

    Event::assertDispatched('igniter.user.beforeRegister', fn($eventName, $eventPayload): bool => $eventPayload[0] === $data);
    Event::assertDispatched('igniter.user.register', fn($eventName, $eventPayload): bool => $eventPayload[0] === $result && $eventPayload[1] === $data);
});

it('registers customer with activation required', function(): void {
    Event::fake();
    $customerGroup = CustomerGroup::factory()->create(['approval' => true]);
    $data = ['email' => 'user@example.com', 'password' => 'password', 'customer_group_id' => $customerGroup->getKey()];
    Auth::shouldReceive('getProvider->register')->with($data, false)->andReturn(Mockery::mock(Customer::class));
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->handle($data, false);

    expect($result)->toBeInstanceOf(Customer::class);
});

it('throws exception when activation code is invalid', function(): void {
    expect(fn() => (new RegisterCustomer)->activate('invalid_code'))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );
});

it('throws exception when the email address is already verified', function(): void {
    Customer::factory()->create([
        'status' => true,
        'is_activated' => true,
        'activation_code' => hash('sha256', 'valid_code'),
        'email_verified_at' => now(),
    ]);

    expect(fn() => (new RegisterCustomer)->activate('valid_code'))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );
});

it('does not activate with the stored activation code hash', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null, 'is_activated' => false]);
    $customer->generateEmailVerificationCode();

    expect(fn() => (new RegisterCustomer)->activate($customer->fresh()->activation_code))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );
});

it('throws exception when the activation code is empty', function(): void {
    Customer::factory()->create(['activation_code' => null, 'email_verified_at' => null]);

    expect(fn() => (new RegisterCustomer)->activate(''))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );
});

it('throws exception when the verification link has expired', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null]);
    $code = $customer->generateEmailVerificationCode();

    $this->travel(Customer::EMAIL_VERIFICATION_EXPIRE_DAYS + 1)->days();

    expect(fn() => (new RegisterCustomer)->activate($code))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_verification_expired'),
    );
    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('verifies the email address, claims guest data and logs in an approved customer', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com',
        'status' => true,
        'is_activated' => true,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    Auth::shouldReceive('login')->once();

    $result = (new RegisterCustomer)->activate($code);

    expect($result->getKey())->toBe($customer->getKey())
        ->and($result->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('verifies the email address but does not log in a customer awaiting approval', function(): void {
    $customer = Customer::factory()->create([
        'status' => true,
        'is_activated' => false,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->activate($code);

    expect($result->hasVerifiedEmail())->toBeTrue()
        ->and($result->fresh()->is_activated)->toBeFalse();
});

it('does not claim guest data or log in when a customer registers', function(bool $requiresApproval): void {
    $group = CustomerGroup::factory()->create(['approval' => $requiresApproval]);
    $address = Address::factory()->create(['customer_id' => null]);
    $order = Order::factory()->create([
        'customer_id' => null,
        'email' => 'victim@example.com',
        'address_id' => $address->getKey(),
    ]);
    $reservation = Reservation::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);

    $customer = (new RegisterCustomer)->handle([
        'first_name' => 'Eve',
        'last_name' => 'Attacker',
        'email' => 'victim@example.com',
        'password' => 'attacker-password',
        'customer_group_id' => $group->getKey(),
        'status' => true,
        'email_verified_at' => now(),
    ]);

    expect($customer->hasVerifiedEmail())->toBeFalse()
        ->and(Auth::check())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($reservation->fresh()->customer_id)->toBeNull()
        ->and($address->fresh()->customer_id)->toBeNull();
})->with([
    'group without approval' => [false],
    'group with approval' => [true],
]);
