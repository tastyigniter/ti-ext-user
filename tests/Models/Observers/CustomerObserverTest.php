<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Models\Observers;

use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Igniter\User\Models\Observers\CustomerObserver;
use Mockery;

it('saves customer guest order on created when the email address is verified', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->email_verified_at = now();
    $customer->shouldReceive('saveCustomerGuestOrder')->once();

    $observer = new CustomerObserver;
    $observer->created($customer);
});

it('does not save customer guest order on created when the email address is not verified', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->email_verified_at = null;
    $customer->shouldReceive('saveCustomerGuestOrder')->never();

    $observer = new CustomerObserver;
    $observer->created($customer);
});

it('approves the customer if group does not require approval and status is true', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $group = Mockery::mock(CustomerGroup::class);
    $group->shouldReceive('requiresApproval')->andReturn(false);
    $customer->status = true;
    $customer->is_activated = null;
    $customer->shouldReceive('extendableGet')->with('group')->andReturn($group);
    $customer->shouldReceive('restorePurgedValues')->once();
    $customer->shouldReceive('approve')->once();
    $customer->shouldReceive('completeActivation')->never();
    $customer->exists = true;

    $observer = new CustomerObserver;
    $observer->saved($customer);
});

it('saves addresses if addresses attribute exists', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('getAttributes')->andReturn(['addresses' => ['address1', 'address2']]);
    $customer->shouldReceive('saveAddresses')->with(['address1', 'address2'])->once();
    $customer->exists = true;

    $observer = new CustomerObserver;
    $observer->saved($customer);
});

it('revokes tokens when customer is disabled', function(): void {
    $tokens = Mockery::mock();
    $tokens->shouldReceive('delete')->once();

    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->status = false;
    $customer->shouldReceive('wasChanged')->with('status')->andReturnTrue();
    $customer->shouldReceive('tokens')->andReturn($tokens);

    (new CustomerObserver)->updated($customer);
});

it('does not revoke tokens when customer status is unchanged', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->shouldReceive('wasChanged')->with('status')->andReturnFalse();
    $customer->shouldNotReceive('tokens');

    (new CustomerObserver)->updated($customer);
});

it('does not revoke tokens when customer is enabled', function(): void {
    $customer = Mockery::mock(Customer::class)->makePartial();
    $customer->status = true;
    $customer->shouldReceive('wasChanged')->with('status')->andReturnTrue();
    $customer->shouldNotReceive('tokens');

    (new CustomerObserver)->updated($customer);
});
