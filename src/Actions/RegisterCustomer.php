<?php

declare(strict_types=1);

namespace Igniter\User\Actions;

use Igniter\Flame\Exception\ApplicationException;
use Igniter\User\Facades\Auth;
use Igniter\User\Models\Customer;
use Igniter\User\Models\CustomerGroup;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;

class RegisterCustomer
{
    public const string REGISTRANT_SESSION_KEY = 'igniter.user.registrant';

    public Customer $customer;

    public function handle(array $data = [], ?bool $activate = null): Customer
    {
        Event::dispatch('igniter.user.beforeRegister', [&$data]);

        if (array_key_exists('customer_group_id', $data)) {
            $customerGroup = CustomerGroup::query()->find($data['customer_group_id']);
        } else {
            $customerGroup = CustomerGroup::getDefault();
            $data['customer_group_id'] = $customerGroup?->getKey();
        }

        if (is_null($activate)) {
            /** @var CustomerGroup|null $customerGroup */
            $requireActivation = $customerGroup?->requiresApproval();
            $autoActivation = !$requireActivation;
        } else {
            $autoActivation = $activate;
        }

        /** @var Customer $customer */
        $customer = Auth::getProvider()->register($data, $autoActivation);

        Event::dispatch('igniter.user.register', [$customer, $data]);

        static::rememberRegistrant($customer);

        return $this->customer = $customer;
    }

    /**
     * Verifies the email address with the code from the verification link.
     *
     * The link proves control of the email address, but not that the person who
     * clicks it is the one who registered and set the password: anyone can register
     * an account with someone else's email address. Guest orders, reservations and
     * addresses are claimed and the customer is signed in only when both are proven,
     * by the account password or by clicking the link in the browser that registered.
     * Otherwise the address is verified without claiming guest data or signing in.
     *
     * @param string|null $password The account password, when the verification page asks for it.
     */
    public function activate(string $code, ?string $password = null)
    {
        $customer = $this->findCustomerToVerify($code);

        throw_if($password !== null && !$this->passwordMatches($customer, $password),
            new ApplicationException(lang('igniter.user::default.reset.alert_activation_failed')),
        );

        $registrantProven = $password !== null || static::isRegistrant($customer);

        throw_unless($customer->completeEmailVerification($code),
            new ApplicationException(lang('igniter.user::default.reset.alert_activation_failed')),
        );

        if ($registrantProven) {
            static::forgetRegistrant();

            $customer->saveCustomerGuestOrder();

            if ($customer->is_activated && $customer->isEnabled()) {
                Auth::login($customer);
            }
        }

        return $this->customer = $customer;
    }

    /**
     * Whether the verification page must ask for the account password: the code is
     * valid, but the link was opened outside the browser that registered the account.
     */
    public function requiresPasswordToActivate(string $code): bool
    {
        $customer = rescue(fn(): Customer => $this->findCustomerToVerify($code), report: false);

        return $customer instanceof Customer && !static::isRegistrant($customer);
    }

    public static function rememberRegistrant(Customer $customer): void
    {
        session()->put(static::REGISTRANT_SESSION_KEY, [
            'id' => $customer->getKey(),
            'email' => hash('sha256', strtolower($customer->email)),
        ]);
    }

    public static function isRegistrant(Customer $customer): bool
    {
        $registrant = session()->get(static::REGISTRANT_SESSION_KEY);

        return is_array($registrant)
            && ($registrant['id'] ?? null) === $customer->getKey()
            && hash_equals((string)($registrant['email'] ?? ''), hash('sha256', strtolower($customer->email)));
    }

    public static function forgetRegistrant(): void
    {
        session()->forget(static::REGISTRANT_SESSION_KEY);
    }

    protected function findCustomerToVerify(string $code): Customer
    {
        /** @var Customer|null $customer */
        $customer = $code !== '' ? Customer::query()->whereActivationCode($code)->first() : null;

        throw_unless($customer && !$customer->hasVerifiedEmail(),
            new ApplicationException(lang('igniter.user::default.reset.alert_activation_failed')),
        );

        throw_if($customer->emailVerificationCodeHasExpired(),
            new ApplicationException(lang('igniter.user::default.reset.alert_verification_expired')),
        );

        return $customer;
    }

    protected function passwordMatches(Customer $customer, string $password): bool
    {
        return $password !== '' && is_string($customer->password) && $customer->password !== ''
            && Hash::check($password, $customer->password);
    }
}
