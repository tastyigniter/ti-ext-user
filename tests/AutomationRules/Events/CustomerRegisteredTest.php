<?php

declare(strict_types=1);

namespace Igniter\User\Tests\AutomationRules\Events;

use Igniter\User\AutomationRules\Events\CustomerRegistered;
use Igniter\User\Models\Customer;

it('returns correct event details', function(): void {
    $event = new CustomerRegistered;

    $result = $event->eventDetails();

    expect($result)->toBe([
        'name' => 'Customer Registered Event',
        'description' => 'When a customer registers',
        'group' => 'customer',
    ]);
});

it('makes named params from the registered customer', function(): void {
    $customer = Customer::factory()->create(['first_name' => 'John', 'last_name' => 'Doe']);

    $result = CustomerRegistered::makeParamsFromEvent([$customer, ['first_name' => 'John']]);

    expect($result['customer']->getKey())->toBe($customer->getKey())
        ->and($result['first_name'])->toBe('John')
        ->and($result['full_name'])->toBe('John Doe')
        ->and($result['email'])->toBe($customer->email);
});

it('makes no params without a customer', function(): void {
    expect(CustomerRegistered::makeParamsFromEvent([]))->toBe([]);
});
