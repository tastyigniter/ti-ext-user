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
    Auth::shouldReceive('getProvider->register')->with($data, true)->andReturn(Mockery::mock(Customer::class)->makePartial());
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->handle($data);

    expect($result)->toBeInstanceOf(Customer::class);

    Event::assertDispatched('igniter.user.beforeRegister', fn($eventName, $eventPayload): bool => $eventPayload[0] === $data);
    Event::assertDispatched('igniter.user.register', fn($eventName, $eventPayload): bool => $eventPayload[0] === $result && $eventPayload[1] === $data);
});

it('registers customer with default customer group and fires events correctly', function(): void {
    Event::fake();
    $data = ['email' => 'user@example.com', 'password' => 'password', 'customer_group_id' => CustomerGroup::getDefault()->getKey()];
    Auth::shouldReceive('getProvider->register')->with($data, true)->andReturn(Mockery::mock(Customer::class)->makePartial());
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
    Auth::shouldReceive('getProvider->register')->with($data, false)->andReturn(Mockery::mock(Customer::class)->makePartial());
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

it('verifies the email address, claims guest data and logs in when opened in the browser that registered', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com',
        'status' => true,
        'is_activated' => true,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    RegisterCustomer::rememberRegistrant($customer);
    Auth::shouldReceive('login')->once();

    $action = new RegisterCustomer;
    expect($action->requiresPasswordToActivate($code))->toBeFalse();

    $result = $action->activate($code);

    expect($result->getKey())->toBe($customer->getKey())
        ->and($result->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($customer->getKey())
        ->and(session()->has(RegisterCustomer::REGISTRANT_SESSION_KEY))->toBeFalse();
});

it('verifies the email address, claims guest data and logs in with the account password', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com',
        'password' => 'owner-password',
        'status' => true,
        'is_activated' => true,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    Auth::shouldReceive('login')->once();

    $action = new RegisterCustomer;
    expect($action->requiresPasswordToActivate($code))->toBeTrue();

    $result = $action->activate($code, 'owner-password');

    expect($result->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('does not claim guest data or log in when someone else registered with the email address', function(): void {
    $address = Address::factory()->create(['customer_id' => null]);
    $order = Order::factory()->create([
        'customer_id' => null,
        'email' => 'victim@example.com',
        'address_id' => $address->getKey(),
    ]);
    $reservation = Reservation::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'victim@example.com',
        'password' => 'attacker-password',
        'status' => true,
        'is_activated' => true,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    Auth::shouldReceive('login')->never();

    $result = (new RegisterCustomer)->activate($code);

    expect($result->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($reservation->fresh()->customer_id)->toBeNull()
        ->and($address->fresh()->customer_id)->toBeNull();
});

it('does not verify the email address with a wrong password', function(string $password): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'victim@example.com',
        'password' => 'attacker-password',
        'status' => true,
        'is_activated' => true,
        'email_verified_at' => null,
    ]);
    $code = $customer->generateEmailVerificationCode();
    Auth::shouldReceive('login')->never();

    expect(fn() => (new RegisterCustomer)->activate($code, $password))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($customer->fresh()->activation_code)->not->toBeNull()
        ->and($order->fresh()->customer_id)->toBeNull();
})->with([
    'wrong password' => ['guess'],
    'empty password' => [''],
]);

it('does not treat the browser as the registrant after the email address changed', function(): void {
    $customer = Customer::factory()->create(['email' => 'attacker@example.com', 'email_verified_at' => null]);
    RegisterCustomer::rememberRegistrant($customer);

    Customer::query()->whereKey($customer->getKey())->update(['email' => 'victim@example.com']);

    expect(RegisterCustomer::isRegistrant($customer->fresh()))->toBeFalse()
        ->and(RegisterCustomer::isRegistrant($customer))->toBeTrue();
});

it('does not ask for a password when the verification code is invalid', function(): void {
    expect((new RegisterCustomer)->requiresPasswordToActivate('invalid'))->toBeFalse();
});

it('remembers the registering browser when a customer registers', function(): void {
    $customer = (new RegisterCustomer)->handle([
        'first_name' => 'John',
        'last_name' => 'Doe',
        'email' => 'owner@example.com',
        'password' => 'password',
        'status' => true,
    ]);

    expect(RegisterCustomer::isRegistrant($customer))->toBeTrue();
});

it('does not verify a pending code after the email address was changed to someone else\'s', function(): void {
    // GHSA-9cqm-jqr2-57x3: register with your own address, change the address to the
    // victim's (e.g. through PATCH /api/customers/{id}) and use the code sent to your own.
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = (new RegisterCustomer)->handle([
        'first_name' => 'Eve',
        'last_name' => 'Attacker',
        'email' => 'attacker@example.com',
        'password' => 'attacker-password',
        'status' => true,
    ]);
    $code = $customer->generateEmailVerificationCode();

    $customer->email = 'victim@example.com';
    $customer->save();

    expect(fn() => (new RegisterCustomer)->activate($code))->toThrow(
        ApplicationException::class, lang('igniter.user::default.reset.alert_activation_failed'),
    );
    expect(fn() => (new RegisterCustomer)->activate($code, 'attacker-password'))->toThrow(ApplicationException::class);

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and(Auth::check())->toBeFalse();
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
