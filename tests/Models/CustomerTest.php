<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Models;

use Igniter\Api\Models\Token;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Traits\Purgeable;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Reservation\Models\Reservation;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\System\Models\Concerns\SendsMailTemplate;
use Igniter\System\Models\Concerns\Switchable;
use Igniter\User\Exceptions\CustomerNotApprovedException;
use Igniter\User\Exceptions\EmailNotVerifiedException;
use Igniter\User\Models\Address;
use Igniter\User\Models\Concerns\SendsInvite;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Mockery;

it('returns dropdown options for enabled customers', function(): void {
    $customer = Customer::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);

    $result = Customer::getDropdownOptions();

    expect($result[$customer->getKey()])->toBe('John Doe');
});

it('returns empty array when no enabled customers are present', function(): void {
    $result = Customer::getDropdownOptions();

    expect($result)->toBeEmpty();
});

it('returns full name as concatenation of first and last name', function(): void {
    $customer = new Customer;
    $customer->first_name = 'John';
    $customer->last_name = 'Doe';

    expect($customer->full_name)->toBe('John Doe');
});

it('returns email in lowercase', function(): void {
    $customer = new Customer;
    $customer->email = 'John.Doe@Example.com';

    expect($customer->email)->toBe('john.doe@example.com');
});

it('returns when group does not require approval', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class)->makePartial();
    $group->shouldReceive('requiresApproval')->andReturnFalse();
    $customer->group = $group;
    $customer->email_verified_at = now();

    $result = $customer->beforeLogin();

    expect($result)->toBeNull();
});

it('returns when customer is activated and enabled', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class)->makePartial();
    $group->shouldReceive('requiresApproval')->andReturnTrue();
    $customer->is_activated = true;
    $customer->email_verified_at = now();
    $customer->group = $group;
    $customer->shouldReceive('isEnabled')->andReturnTrue();

    $result = $customer->beforeLogin();

    expect($result)->toBeNull();
});

it('throws exception if customer group requires approval and customer is not activated', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class)->makePartial();
    $group->shouldReceive('requiresApproval')->andReturnTrue();
    $customer->group = $group;
    $customer->is_activated = false;
    $customer->email_verified_at = now();
    $customer->shouldReceive('isEnabled')->andReturnTrue();

    expect(fn() => $customer->beforeLogin())->toThrow(
        CustomerNotApprovedException::class,
        'Your account is awaiting approval. You can sign in once the site administrator approves it.',
    );
});

it('keeps the not active error for an approved customer that is disabled', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class)->makePartial();
    $group->shouldReceive('requiresApproval')->andReturnTrue();
    $customer->group = $group;
    $customer->is_activated = true;
    $customer->email_verified_at = now();
    $customer->shouldReceive('isEnabled')->andReturnFalse();

    expect(fn() => $customer->beforeLogin())->toThrow(SystemException::class);
});

it('refuses login while the email address is not verified', function(bool $requiresApproval): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class)->makePartial();
    $group->shouldReceive('requiresApproval')->andReturn($requiresApproval);
    $customer->group = $group;
    $customer->is_activated = true;
    $customer->email_verified_at = null;
    $customer->shouldReceive('isEnabled')->andReturnTrue();

    expect(fn() => $customer->beforeLogin())->toThrow(
        EmailNotVerifiedException::class, lang('igniter.user::default.login.alert_email_not_verified'),
    );
})->with([
    'group without approval' => [false],
    'group with approval' => [true],
]);

it('updates last login timestamp after login', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('saveQuietly')->once();

    $customer->afterLogin();

    expect($customer->last_login)->toBeInstanceOf(Carbon::class);
});

it('extends user query to include only enabled users', function(): void {
    $query = Mockery::mock(Builder::class);
    $query->shouldReceive('isEnabled')->once();

    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->extendUserQuery($query);
});

it('returns true when customer is enabled', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('isEnabled')->andReturnTrue();

    $result = $customer->enabled();

    expect($result)->toBeTrue();
});

it('returns addresses grouped by their keys', function(): void {
    $address1 = Mockery::mock(Address::class)->makePartial();
    $address1->shouldReceive('getKey')->andReturn(1);
    $address2 = Mockery::mock(Address::class)->makePartial();
    $address2->shouldReceive('getKey')->andReturn(2);

    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('addresses->get')->andReturn(collect([$address1, $address2]));

    $result = $customer->listAddresses();

    expect($result->keys()->all())->toBe([1, 2]);
});

it('returns empty collection when no addresses are present', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('addresses->get')->andReturn(collect());

    $result = $customer->listAddresses();

    expect($result->isEmpty())->toBeTrue();
});

it('returns all customer registration dates', function(): void {
    $dates = ['2023-01-01', '2023-02-01'];
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('pluckDates')->with('created_at')->andReturn($dates);

    $result = $customer->getCustomerDates();

    expect($result)->toBe($dates);
});

it('returns empty array when no registration dates are present', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('pluckDates')->with('created_at')->andReturn([]);

    $result = $customer->getCustomerDates();

    expect($result)->toBe([]);
});

it('saves addresses and deletes old addresses not in the list', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('getKey')->andReturn(1);
    $customer->shouldReceive('addresses->updateOrCreate')->andReturnUsing(function($attributes, $values) {
        $address = Mockery::mock(Address::class);
        $address->shouldReceive('getKey')->andReturn(1);

        return $address;
    });
    $customer->shouldReceive('addresses->whereNotIn->delete')->once();

    $addresses = [
        ['address_id' => 1, 'country_id' => 1, 'address' => '123 Street'],
        ['address_id' => 2, 'address' => '456 Avenue'],
    ];

    $customer->saveAddresses($addresses);
});

it('returns false when saving addresses if customer key is not numeric', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('getKey')->andReturn(null);

    $result = $customer->saveAddresses([]);

    expect($result)->toBeFalse();
});

it('throws exception when saving default address if address does not belong to customer', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('addresses->find')->andReturn(null);

    expect(fn() => $customer->saveDefaultAddress(1))->toThrow(ApplicationException::class);
});

it('sets default address for customer', function(): void {
    $address = Mockery::mock(Address::class)->makePartial();
    $address->shouldReceive('getKey')->andReturn(1);

    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('addresses->find')->andReturn($address);
    $customer->shouldReceive('save')->once();

    $result = $customer->saveDefaultAddress(1);

    expect($result->address_id)->toBe(1);
});

it('deletes customer address if it belongs to the customer', function(): void {
    $address = Mockery::mock(Address::class);
    $address->shouldReceive('delete')->once();

    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('addresses->find')->andReturn($address);

    $result = $customer->deleteCustomerAddress(1);

    expect($result)->toBe($address);
});

it('updates guest orders, address and reservations matching customer email', function(): void {
    $customer = Customer::factory()->create();
    $customer->email = 'john.doe@example.com';
    $address = Address::factory()->create();
    $reservation = Reservation::factory()->create(['email' => $customer->email]);
    $order = Order::factory()->create([
        'customer_id' => null,
        'email' => $customer->email,
        'address_id' => $address->getKey(),
    ]);

    $customerId = $customer->getKey();
    $result = $customer->saveCustomerGuestOrder();

    expect($result)->toBeTrue()
        ->and($reservation->fresh()->customer_id)->toBe($customerId)
        ->and($order->fresh()->customer_id)->toBe($customerId)
        ->and($address->fresh()->customer_id)->toBe($customerId);
});

it('claims legacy zero customer id guest orders matching the customer email', function(): void {
    $customer = Customer::factory()->create(['email' => 'john.doe@example.com']);
    $order = Order::factory()->create([
        'customer_id' => 0,
        'email' => $customer->email,
    ]);
    $reservation = Reservation::factory()->create([
        'customer_id' => 0,
        'email' => $customer->email,
    ]);

    $customer->saveCustomerGuestOrder();

    expect($order->fresh()->customer_id)->toBe($customer->getKey())
        ->and($reservation->fresh()->customer_id)->toBe($customer->getKey());
});

it('does not claim guest orders belonging to another email', function(): void {
    $customer = Customer::factory()->create(['email' => 'john.doe@example.com']);
    $strangersOrder = Order::factory()->create([
        'customer_id' => 0,
        'email' => 'jane.roe@example.com',
    ]);
    $strangersReservation = Reservation::factory()->create([
        'customer_id' => 0,
        'email' => 'jane.roe@example.com',
    ]);

    $customer->saveCustomerGuestOrder();

    expect($strangersOrder->fresh()->customer_id)->toBe(0)
        ->and($strangersReservation->fresh()->customer_id)->toBe(0);
});

it('does not move an address that another customer owns', function(): void {
    $owner = Customer::factory()->create(['email' => 'owner@example.com']);
    $ownedAddress = Address::factory()->create(['customer_id' => $owner->getKey()]);
    $guestAddress = Address::factory()->create(['customer_id' => null]);
    // An order the owner placed before changing their email address.
    Order::factory()->create([
        'customer_id' => $owner->getKey(),
        'email' => 'old@example.com',
        'address_id' => $ownedAddress->getKey(),
    ]);
    $guestOrder = Order::factory()->create([
        'customer_id' => null,
        'email' => 'old@example.com',
        'address_id' => $guestAddress->getKey(),
    ]);

    $customer = Customer::factory()->create(['email' => 'old@example.com']);
    $customer->saveCustomerGuestOrder();

    expect($ownedAddress->fresh()->customer_id)->toBe($owner->getKey())
        ->and($guestAddress->fresh()->customer_id)->toBe($customer->getKey())
        ->and($guestOrder->fresh()->customer_id)->toBe($customer->getKey());
});

it('does not claim guest data when an unverified customer is created', function(): void {
    $address = Address::factory()->create(['customer_id' => null]);
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com', 'address_id' => $address->getKey()]);
    $reservation = Reservation::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);

    $customer = Customer::factory()->create(['email' => 'victim@example.com', 'email_verified_at' => null]);

    expect($customer->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($reservation->fresh()->customer_id)->toBeNull()
        ->and($address->fresh()->customer_id)->toBeNull();
});

it('does not claim guest data when a verified customer is created', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);

    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);

    expect($customer->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('does not allow email verification fields to be mass assigned', function(): void {
    $customer = new Customer;
    $customer->fill(['email_verified_at' => now(), 'email_verification_sent_at' => now()]);

    expect($customer->email_verified_at)->toBeNull()
        ->and($customer->email_verification_sent_at)->toBeNull();
});

it('generates an email verification code and records when it was sent', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null]);

    $code = $customer->generateEmailVerificationCode();

    $customer = $customer->fresh();
    expect($code)->toBeString()->toHaveLength(42)
        ->and($customer->activation_code)->toBe(hash('sha256', $code))
        ->and($customer->activation_code)->not->toBe($code)
        ->and($customer->email_verification_sent_at)->not->toBeNull()
        ->and($customer->emailVerificationCodeHasExpired())->toBeFalse();
});

it('verifies the email address with a valid code without claiming guest data', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $reservation = Reservation::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null]);
    $code = $customer->generateEmailVerificationCode();

    expect($order->fresh()->customer_id)->toBeNull()
        ->and($customer->completeEmailVerification($code))->toBeTrue();

    $customer = $customer->fresh();
    expect($customer->hasVerifiedEmail())->toBeTrue()
        ->and($customer->activation_code)->toBeNull()
        ->and($customer->email_verification_sent_at)->toBeNull()
        ->and($order->fresh()->customer_id)->toBeNull()
        ->and($reservation->fresh()->customer_id)->toBeNull();
});

it('does not verify the email address with a wrong, empty or expired code', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null]);
    $code = $customer->generateEmailVerificationCode();

    expect($customer->completeEmailVerification('wrong-code'))->toBeFalse()
        ->and($customer->completeEmailVerification(''))->toBeFalse();

    $this->travel(Customer::EMAIL_VERIFICATION_EXPIRE_DAYS)->days();
    $this->travel(1)->minutes();

    expect($customer->emailVerificationCodeHasExpired())->toBeTrue()
        ->and($customer->completeEmailVerification($code))->toBeFalse()
        ->and($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('treats a missing verification sent time as expired', function(): void {
    $customer = new Customer;

    expect($customer->emailVerificationCodeHasExpired())->toBeTrue();
});

it('approves the customer without verifying the email address', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com', 'is_activated' => false, 'email_verified_at' => null,
    ]);

    $customer->approve();

    $customer = $customer->fresh();
    expect($customer->is_activated)->toBeTrue()
        ->and($customer->activated_at)->not->toBeNull()
        ->and($customer->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('approves without verifying the email address or claiming guest data when approved by an admin', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com', 'is_activated' => false, 'email_verified_at' => null,
    ]);

    $customer->approveByAdmin();

    $customer = $customer->fresh();
    expect($customer->is_activated)->toBeTrue()
        ->and($customer->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('does not claim guest data when an already verified customer is approved by an admin', function(): void {
    $customer = Customer::factory()->create([
        'email' => 'owner@example.com', 'is_activated' => false, 'email_verified_at' => now(),
    ]);
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);

    $customer->approveByAdmin();

    expect($customer->fresh()->is_activated)->toBeTrue()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('marks the email address unverified', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => now()]);

    $customer->markEmailAsUnverified();

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('verifies the email address and claims guest data after a password reset', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null]);
    $code = $customer->resetPassword();

    expect($customer->fresh()->completeResetPassword($code, 'new-password'))->toBeTrue();

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($order->fresh()->customer_id)->toBe($customer->getKey());
});

it('does not verify the email address after a failed password reset', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => null]);
    $customer->resetPassword();

    expect($customer->fresh()->completeResetPassword('wrong-code', 'new-password'))->toBeFalse()
        ->and($customer->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('sends the email verification mail with a new link', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('generateEmailVerificationCode')->once()->andReturn('the-code');
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.activation', 'customer', Mockery::on(
        fn(array $vars): bool => $vars['account_activation_link'] === 'https://example.test/activate?code=the-code',
    ))->once();

    $customer->sendEmailVerification(fn(string $code): string => 'https://example.test/activate?code='.$code);
});

it('sends invite email to customer', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.invite_customer', 'customer', Mockery::on(
        fn(array $vars): bool => array_key_exists('invite_url', $vars),
    ))->once();

    $customer->mailSendInvite();
});

it('sends reset password request email with default links', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.password_reset_request', 'customer', [
        'reset_link' => null,
        'account_login_link' => null,
    ])->once();

    $customer->mailSendResetPasswordRequest();
});

it('sends reset password email with default login link', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.password_reset', 'customer', [
        'account_login_link' => null,
    ])->once();

    $customer->mailSendResetPassword();
});

it('sends registration email to customer and admin if settings allow', function(): void {
    $vars = [
        'account_login_link' => null,
    ];
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->is_activated = true;
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.registration', 'customer', $vars)->once();
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.registration_alert', 'admin', $vars)->once();
    $customer->shouldReceive('fresh')->andReturnSelf();

    setting()->set(['registration_email' => ['customer', 'admin']]);

    $customer->mailSendRegistration();
});

it('holds back the welcome mail but alerts the admin when the customer awaits approval', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['customer', 'admin'], 'site_email' => 'admin@example.com', 'site_name' => 'Site']);
    $customer = Customer::factory()->create(['is_activated' => false, 'email_verified_at' => now()]);

    $customer->mailSendRegistration(['account_login_link' => 'http://localhost/login']);

    Mail::assertNotQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.registration');
    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.registration_alert');
});

it('sends the held back welcome mail when an admin approves a verified customer', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['customer', 'admin']]);
    $customer = Customer::factory()->create(['is_activated' => false, 'email_verified_at' => now()]);

    $customer->approveByAdmin();

    Mail::assertQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.registration'
        && $mailable->hasTo($customer->email)
        && array_key_exists('account_login_link', $mailable->viewData));
    Mail::assertNotQueued(AnonymousTemplateMailable::class, fn($mailable): bool => $mailable->getTemplateCode() === 'igniter.user::mail.registration_alert');
});

it('sends no welcome mail when an admin approves a customer yet to verify the email address', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['customer', 'admin']]);
    $customer = Customer::factory()->create(['is_activated' => false, 'email_verified_at' => null]);

    $customer->approveByAdmin();

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('sends no welcome mail when an admin approves an account already approved', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['customer', 'admin']]);
    $customer = Customer::factory()->create(['is_activated' => true, 'email_verified_at' => now()]);

    $customer->approveByAdmin();

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('does not send the welcome mail on approval when the setting leaves the customer out', function(): void {
    Mail::fake();
    setting()->set(['registration_email' => ['admin']]);
    $customer = Customer::factory()->create(['is_activated' => false, 'email_verified_at' => now()]);

    $customer->approveByAdmin();

    Mail::assertNothingQueued();
    Mail::assertNothingSent();
});

it('does not send registration email when disabled', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldNotReceive('mailSend');

    setting()->set(['registration_email' => '']);

    $customer->mailSendRegistration();
});

it('sends email verification email to customer', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('fresh')->andReturnSelf();
    $customer->shouldReceive('mailSend')->with('igniter.user::mail.activation', 'customer', [
        'account_activation_link' => null,
    ])->once();

    $customer->mailSendEmailVerification(['account_activation_link' => null]);
});

it('returns correct recipients for customer type', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->email = 'john.doe@example.com';
    $customer->first_name = 'John';
    $customer->last_name = 'Doe';

    $result = $customer->mailGetRecipients('customer');

    expect($result)->toBe([['john.doe@example.com', 'John Doe']]);
});

it('returns correct recipients for admin type', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();

    setting()->set(['site_email' => 'admin@example.com', 'site_name' => 'Admin']);

    $result = $customer->mailGetRecipients('admin');

    expect($result)->toBe([['admin@example.com', 'Admin']]);
});

it('returns empty array for unknown recipient type', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();

    $result = $customer->mailGetRecipients('unknown');

    expect($result)->toBe([]);
});

it('returns correct mail data', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('fresh')->andReturnSelf();
    $customer->email = 'john.doe@example.com';
    $customer->first_name = 'John';
    $customer->last_name = 'Doe';

    $result = $customer->mailGetData();

    expect($result['email'])->toBe('john.doe@example.com')
        ->and($result['full_name'])->toBe('John Doe')
        ->and($result['customer'])->toBe($customer);
});

it('registers a new customer and activates if specified', function(): void {
    $attributes = ['first_name' => 'John', 'last_name' => 'Doe', 'email' => 'john.doe@example.com'];

    $result = (new Customer)->register($attributes, true);

    expect($result->first_name)->toBe('John')
        ->and($result->last_name)->toBe('Doe')
        ->and($result->email)->toBe('john.doe@example.com')
        ->and($result->password)->toBeNull();
});

it('returns correct broadcast notification channel', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('getKey')->andReturn(1);

    $result = $customer->receivesBroadcastNotificationsOn();

    expect($result)->toBe('main.users.1');
});

it('configures customer model correctly', function(): void {
    $customer = new Customer;

    expect(class_uses_recursive($customer))
        ->toContain(Purgeable::class)
        ->toContain(SendsInvite::class)
        ->toContain(SendsMailTemplate::class)
        ->toContain(Switchable::class)
        ->and($customer->getTable())->toBe('customers')
        ->and($customer->getKeyName())->toBe('customer_id')
        ->and($customer->getGuarded())->toBe([
            'reset_code', 'activation_code', 'remember_token',
            'email_verified_at', 'email_verification_sent_at',
        ])
        ->and($customer->getHidden())->toBe(['password', 'remember_token', 'reset_code', 'reset_time', 'activation_code', 'ip_address'])
        ->and($customer->getAppends())->toBe(['full_name'])
        ->and($customer->getCasts()['customer_id'])->toBe('integer')
        ->and($customer->getCasts()['password'])->toBe('hashed')
        ->and($customer->getCasts()['address_id'])->toBe('integer')
        ->and($customer->getCasts()['customer_group_id'])->toBe('integer')
        ->and($customer->getCasts()['newsletter'])->toBe('boolean')
        ->and($customer->getCasts()['is_activated'])->toBe('boolean')
        ->and($customer->getCasts()['last_login'])->toBe('datetime')
        ->and($customer->getCasts()['invited_at'])->toBe('datetime')
        ->and($customer->getCasts()['activated_at'])->toBe('datetime')
        ->and($customer->getCasts()['email_verified_at'])->toBe('datetime')
        ->and($customer->getCasts()['email_verification_sent_at'])->toBe('datetime')
        ->and($customer->getCasts()['reset_time'])->toBe('datetime')
        ->and($customer->relation['hasMany']['addresses'])->toBe([Address::class, 'delete' => true])
        ->and($customer->relation['hasMany']['orders'])->toBe([Order::class])
        ->and($customer->relation['hasMany']['reservations'])->toBe([Reservation::class])
        ->and($customer->relation['belongsTo']['group'])->toBe([CustomerGroup::class, 'foreignKey' => 'customer_group_id'])
        ->and($customer->relation['belongsTo']['address'])->toBe(Address::class)
        ->and($customer->getPurgeableAttributes())->toBe(['addresses', 'send_invite']);
});

it('does not serialize credentials or reset codes', function(): void {
    $customer = Customer::factory()->create();
    $customer->resetPassword();
    $customer->getActivationCode();

    expect($customer->fresh()->toArray())->not->toHaveKeys([
        'password', 'remember_token', 'reset_code', 'reset_time', 'activation_code', 'ip_address',
    ]);
});

it('completes customer reset password end to end with the plain reset code', function(): void {
    $customer = Customer::factory()->create();
    $resetCode = $customer->resetPassword();

    $storedCode = Customer::query()->whereKey($customer->getKey())->value('reset_code');
    $found = Customer::query()->whereResetCode($resetCode)->first();

    expect($storedCode)->toBe(Customer::hashResetCode($resetCode))
        ->and($customer->reset_code)->toBe($resetCode)
        ->and(Customer::query()->whereResetCode($storedCode)->first())->toBeNull()
        ->and($found?->getKey())->toBe($customer->getKey())
        ->and($found->completeResetPassword($resetCode, 'Pa$$w0rd!!!'))->toBeTrue()
        ->and(Hash::check('Pa$$w0rd!!!', $customer->fresh()->password))->toBeTrue();
});

it('claims guest data and signs out other sessions after a password reset of a verified customer', function(): void {
    Event::fake(['igniter.user.customerPasswordReset']);
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    Token::createToken($customer, 'device', ['*']);
    Customer::query()->whereKey($customer->getKey())->update(['remember_token' => 'remembered']);
    $code = $customer->resetPassword();

    expect($customer->fresh()->completeResetPassword($code, 'new-password'))->toBeTrue();

    expect($order->fresh()->customer_id)->toBe($customer->getKey())
        ->and($customer->tokens()->count())->toBe(0)
        ->and($customer->fresh()->remember_token)->toBeNull();

    Event::assertDispatched('igniter.user.customerPasswordReset', fn($event, $payload): bool => $payload[0]->is($customer) && $payload[1] === true);
});

it('reports that the customer was unverified when the password is reset', function(): void {
    Event::fake(['igniter.user.customerPasswordReset']);
    $customer = Customer::factory()->create(['email_verified_at' => null]);
    $code = $customer->resetPassword();

    $customer->fresh()->completeResetPassword($code, 'new-password');

    Event::assertDispatched('igniter.user.customerPasswordReset', fn($event, $payload): bool => $payload[1] === false);
});

it('does not claim guest data with a wrong password reset code', function(): void {
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => null]);
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'owner@example.com']);
    $customer->resetPassword();

    expect($customer->fresh()->completeResetPassword('wrong-code', 'new-password'))->toBeFalse()
        ->and($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('resets email verification and pending codes when the email address changes', function(): void {
    $customer = Customer::factory()->create(['email' => 'attacker@example.com', 'email_verified_at' => now()]);
    $customer->generateEmailVerificationCode();
    $customer->resetPassword();
    Token::createToken($customer, 'device', ['*']);

    $customer = $customer->fresh();
    $customer->email = 'victim@example.com';
    $customer->save();

    $customer = $customer->fresh();
    expect($customer->email)->toBe('victim@example.com')
        ->and($customer->hasVerifiedEmail())->toBeFalse()
        ->and($customer->activation_code)->toBeNull()
        ->and($customer->email_verification_sent_at)->toBeNull()
        ->and($customer->reset_code)->toBeNull()
        ->and($customer->reset_time)->toBeNull()
        ->and($customer->tokens()->count())->toBe(0);
});

it('keeps email verification when only the letter case of the email address changes', function(): void {
    $customer = Customer::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    Token::createToken($customer, 'device', ['*']);

    $customer->email = 'Owner@Example.com';
    $customer->save();

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($customer->tokens()->count())->toBe(1);
});

it('keeps email verification when other details change', function(): void {
    $customer = Customer::factory()->create(['email_verified_at' => now()]);

    $customer->first_name = 'Changed';
    $customer->save();

    expect($customer->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('does not verify a changed email address with a code sent to the previous address', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = Customer::factory()->create(['email' => 'attacker@example.com', 'email_verified_at' => null]);
    $code = $customer->generateEmailVerificationCode();

    $customer->email = 'victim@example.com';
    $customer->save();

    expect($customer->fresh()->completeEmailVerification($code))->toBeFalse()
        ->and($customer->fresh()->hasVerifiedEmail())->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});

it('does not claim guest data with a password reset code sent to the previous address', function(): void {
    $order = Order::factory()->create(['customer_id' => null, 'email' => 'victim@example.com']);
    $customer = Customer::factory()->create(['email' => 'attacker@example.com', 'email_verified_at' => now()]);
    $code = $customer->resetPassword();

    $customer = $customer->fresh();
    $customer->email = 'victim@example.com';
    $customer->save();

    expect($customer->fresh()->completeResetPassword($code, 'new-password'))->toBeFalse()
        ->and($order->fresh()->customer_id)->toBeNull();
});
