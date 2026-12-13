<?php

declare(strict_types=1);

namespace Igniter\User\Models\Observers;

use Igniter\User\Models\Customer;

class CustomerObserver
{
    /**
     * Guest data is never claimed when an account is created or updated, only when
     * the account holder proves control of the email address (see Customer::saveCustomerGuestOrder()).
     */
    public function updating(Customer $customer): void
    {
        if ($customer->isChangingEmail()) {
            $customer->invalidateEmailVerification();
        }
    }

    public function saved(Customer $customer): void
    {
        $customer->restorePurgedValues();

        if ($customer->group && !$customer->group->requiresApproval() && ($customer->status && is_null($customer->is_activated))) {
            $customer->approve();
        }

        if (array_key_exists('addresses', $customer->getAttributes())) {
            $customer->saveAddresses(array_get($customer->getAttributes(), 'addresses', []));
        }
    }

    public function updated(Customer $customer): void
    {
        if ($customer->wasChanged('status') && $customer->isDisabled()) {
            $customer->tokens()->delete();
        }

        // Tokens were issued for the previous, verified email address.
        if ($customer->wasChanged('email') && !$customer->hasVerifiedEmail()) {
            $customer->tokens()->delete();
        }
    }
}
