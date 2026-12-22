<?php

declare(strict_types=1);

namespace Igniter\User\Models;

use Closure;
use Igniter\Api\Models\Token;
use Igniter\Cart\Models\Order;
use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Relations\HasMany;
use Igniter\Flame\Database\Traits\Purgeable;
use Igniter\Flame\Exception\ApplicationException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Reservation\Models\Reservation;
use Igniter\System\Models\Concerns\SendsMailTemplate;
use Igniter\System\Models\Concerns\Switchable;
use Igniter\System\Models\Country;
use Igniter\User\Auth\Models\User as AuthUserModel;
use Igniter\User\Exceptions\CustomerNotApprovedException;
use Igniter\User\Exceptions\EmailNotVerifiedException;
use Igniter\User\Models\Concerns\SendsInvite;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Override;

/**
 * Customer Model Class
 *
 * @property int $customer_id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property null|string $password
 * @property string|null $telephone
 * @property int|null $address_id
 * @property bool|null $newsletter
 * @property int $customer_group_id
 * @property string|null $ip_address
 * @property Carbon $created_at
 * @property bool $status
 * @property string|null $reset_code
 * @property Carbon|null $reset_time
 * @property string|null $activation_code
 * @property string|null $remember_token
 * @property bool|null $is_activated
 * @property Carbon|null $activated_at
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $email_verification_sent_at
 * @property Carbon|null $last_login
 * @property string|null $last_seen
 * @property Carbon $updated_at
 * @property Carbon|null $invited_at
 * @property string $last_location_area
 * @property null|bool $send_invite
 * @property-read mixed $full_name
 * @property-read DatabaseNotificationCollection<int, Notification> $notifications
 * @property-read int|null $notifications_count
 * @property-read Collection<int, Token> $tokens
 * @property null|CustomerGroup $group
 * @property null|Address $address
 * @property-read Collection<int, Address> $addresses
 * @property-read int|null $tokens_count
 * @method static Builder<static>|Customer query()
 * @method static Builder<static>|Customer selectRaw(string $select)
 * @method static Builder<static>|Customer dropdown(string $column, string $key = null)
 * @method static HasMany<static>|Address addresses()
 * @method static Builder<static>|Customer listFrontEnd(array $options = [])
 * @method static Builder<static>|Customer whereIsEnabled()
 * @method static Builder<static>|Customer whereActivationCode(string $code)
 * @method static array pluckDates(string $column, string $keyFormat = 'Y-m', string $valueFormat = 'F Y')
 * @mixin Model
 */
#[Guarded([
    'reset_code', 'activation_code', 'remember_token',
    'email_verified_at', 'email_verification_sent_at',
])]
#[Hidden(['password', 'remember_token', 'reset_code', 'reset_time', 'activation_code', 'ip_address'])]
#[Table(name: 'customers', key: 'customer_id')]
class Customer extends AuthUserModel
{
    use HasFactory;
    use Purgeable;
    use SendsInvite;
    use SendsMailTemplate;
    use Switchable;

    /**
     * Number of days an email verification link stays valid.
     */
    public const int EMAIL_VERIFICATION_EXPIRE_DAYS = 7;

    public $timestamps = true;

    public $relation = [
        'hasMany' => [
            'addresses' => [Address::class, 'delete' => true],
            'orders' => [Order::class],
            'reservations' => [Reservation::class],
        ],
        'belongsTo' => [
            'group' => [CustomerGroup::class, 'foreignKey' => 'customer_group_id'],
            'address' => Address::class,
        ],
    ];

    protected $purgeable = ['addresses'];

    public $appends = ['full_name'];

    protected $attributes = [
        'last_location_area' => '',
    ];

    protected array $queryModifierSearchableFields = ['first_name', 'last_name', 'email', 'telephone'];

    public static function getDropdownOptions()
    {
        return static::query()
            ->whereIsEnabled()
            ->selectRaw("customer_id, concat(first_name, ' ', last_name) as name")
            ->dropdown('name');
    }

    //
    // Accessors & Mutators
    //

    public function getFullNameAttribute($value): string
    {
        return $this->getCustomerName();
    }

    public function getEmailAttribute($value): string
    {
        return strtolower((string)$value);
    }

    //
    // Events
    //

    #[Override]
    public function beforeLogin(): void
    {
        if (!$this->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException(lang('igniter.user::default.login.alert_email_not_verified'));
        }

        if (!$this->group || !$this->group->requiresApproval()) {
            return;
        }

        if (!$this->is_activated) {
            throw new CustomerNotApprovedException(lang('igniter.user::default.login.alert_account_not_approved'));
        }

        if ($this->isEnabled()) {
            return;
        }

        throw new SystemException(sprintf(
            lang('igniter.user::default.customers.alert_customer_not_active'), $this->email,
        ));
    }

    #[Override]
    public function afterLogin(): void
    {
        $this->last_login = now();
        $this->saveQuietly();
    }

    #[Override]
    public function extendUserQuery($query): void
    {
        $query->isEnabled();
    }

    //
    // Helpers
    //

    public function enabled(): bool
    {
        return $this->isEnabled();
    }

    public function getCustomerName(): string
    {
        return $this->first_name.' '.$this->last_name;
    }

    public function listAddresses()
    {
        return $this->addresses()->get()->groupBy(fn($address) => $address->getKey());
    }

    /**
     * Return all customer registration dates
     *
     * @return array
     */
    public function getCustomerDates()
    {
        return static::pluckDates('created_at');
    }

    public function saveAddresses($addresses): ?bool
    {
        $customerId = $this->getKey();
        if (!is_numeric($customerId)) {
            return false;
        }

        $idsToKeep = [];
        foreach ($addresses as $address) {
            if (!array_key_exists('country_id', $address)) {
                $address['country_id'] = Country::getDefaultKey();
            }

            $customerAddress = $this->addresses()->updateOrCreate(
                array_only($address, ['address_id']),
                array_except($address, ['address_id', 'customer_id']),
            );

            $idsToKeep[] = $customerAddress->getKey();
        }

        $this->addresses()->whereNotIn('address_id', $idsToKeep)->delete();

        return null;
    }

    public function saveDefaultAddress(string|int $addressId): static
    {
        throw_unless($this->addresses()->find($addressId),
            new ApplicationException('Address not found or does not belong to the customer'),
        );

        $this->address_id = $addressId;
        $this->save();

        return $this;
    }

    public function deleteCustomerAddress(string|int $addressId)
    {
        throw_unless($address = $this->addresses()->find($addressId),
            new ApplicationException('Address not found or does not belong to the customer'),
        );

        $address->delete();

        return $address;
    }

    //
    // Email verification
    //

    public function hasVerifiedEmail(): bool
    {
        return !is_null($this->email_verified_at);
    }

    public function generateEmailVerificationCode(): string
    {
        $code = $this->generateActivationCode();

        // Only a hash of the code is stored, like password reset codes.
        $this->updateQuietly([
            'activation_code' => $this->activation_code = static::hashActivationCode($code),
            'email_verification_sent_at' => $this->email_verification_sent_at = $this->freshTimestamp(),
        ]);

        return $code;
    }

    public function emailVerificationCodeHasExpired(): bool
    {
        if (!$this->email_verification_sent_at) {
            return true;
        }

        return $this->email_verification_sent_at->copy()
            ->addDays(static::EMAIL_VERIFICATION_EXPIRE_DAYS)
            ->isPast();
    }

    /**
     * Verifies the email address with the code that was emailed to it. A code is
     * only ever valid for the address it was sent to: changing the email address
     * clears any pending code (see invalidateEmailVerification()).
     *
     * Guest data is not claimed here. A verification link proves control of the
     * email address but not that the person clicking it set the account password,
     * so callers claim guest data only once both are proven.
     */
    public function completeEmailVerification(string $code): bool
    {
        if (!$this->checkActivationCode($code) || $this->emailVerificationCodeHasExpired()) {
            return false;
        }

        $this->markEmailAsVerified();

        return true;
    }

    /**
     * Marks the current email address as verified. This does not claim guest data,
     * call saveCustomerGuestOrder() where ownership of the address is proven.
     */
    public function markEmailAsVerified(): void
    {
        $this->updateQuietly([
            'email_verified_at' => $this->email_verified_at = $this->freshTimestamp(),
            'activation_code' => $this->activation_code = null,
            'email_verification_sent_at' => $this->email_verification_sent_at = null,
        ]);
    }

    public function markEmailAsUnverified(): void
    {
        $this->updateQuietly([
            'email_verified_at' => $this->email_verified_at = null,
        ]);
    }

    /**
     * Whether the email address is being changed to a different address.
     */
    public function isChangingEmail(): bool
    {
        if (!$this->exists || !$this->isDirty('email')) {
            return false;
        }

        return strtolower((string)$this->getRawOriginal('email')) !== strtolower((string)$this->getAttributes()['email']);
    }

    /**
     * Resets the verification state for a new email address: the address is
     * unverified and pending verification and password reset codes, which were
     * sent to the previous address, can no longer be used.
     */
    public function invalidateEmailVerification(): void
    {
        $this->email_verified_at = null;
        $this->activation_code = null;
        $this->email_verification_sent_at = null;
        $this->reset_code = null;
        $this->reset_time = null;
    }

    /**
     * Signs out everywhere: revokes API tokens and remember-me cookies.
     */
    public function revokeSessions(): void
    {
        $this->tokens()->delete();

        $this->updateQuietly([
            'remember_token' => $this->remember_token = null,
        ]);
    }

    public function approve(): void
    {
        $this->updateQuietly([
            'is_activated' => $this->is_activated = true,
            'activated_at' => $this->activated_at = $this->freshTimestamp(),
        ]);
    }

    /**
     * Approves the account. An admin approval is not proof that the registrant owns
     * the email address, so it neither verifies the address nor claims guest data.
     * A verified customer who was awaiting approval gets the welcome mail held back
     * at verification, now that they can log in.
     */
    public function approveByAdmin(): void
    {
        $wasAwaitingApproval = !$this->is_activated;

        $this->approve();

        if ($wasAwaitingApproval && $this->hasVerifiedEmail()) {
            $this->mailSendRegistrationWelcome([
                'account_login_link' => rescue(fn(): string => page_url('account.login'), '', false),
            ]);
        }
    }

    #[Override]
    public function completeResetPassword($code, $password)
    {
        $wasVerified = $this->hasVerifiedEmail();

        if (!$result = parent::completeResetPassword($code, $password)) {
            return $result;
        }

        // The reset code was delivered to the email address, so it proves ownership,
        // and the email owner has just replaced the password. Sign out any session
        // or token created with the previous password.
        if (!$wasVerified) {
            $this->markEmailAsVerified();
        }

        $this->revokeSessions();
        $this->saveCustomerGuestOrder();

        // When the account was unverified, credentials linked to it before now (like
        // social sign-in accounts) were not proven to belong to the email owner.
        Event::dispatch('igniter.user.customerPasswordReset', [$this, $wasVerified]);

        return $result;
    }

    /**
     * Update guest orders, address and reservations matching customer email.
     * Only call this once the customer has proven ownership of the email address.
     *
     * @return bool TRUE on success, or FALSE on failure
     */
    public function saveCustomerGuestOrder(): bool
    {
        $update = ['customer_id' => $this->customer_id];

        // The unclaimed check must stay grouped: without the nesting, SQL's
        // AND-before-OR precedence turns this into
        // "(email = x AND customer_id IS NULL) OR customer_id = 0", which
        // claims every legacy zero-id row in the table regardless of email.
        $unclaimed = fn($query) => $query->whereNull('customer_id')->orWhere('customer_id', 0);

        // Only addresses of the guest orders being claimed, and only while no
        // customer owns them, so another customer's saved address is never moved.
        $guestOrderAddressIds = Order::query()
            ->where('email', $this->email)
            ->where($unclaimed)
            ->whereNotNull('address_id')
            ->pluck('address_id')->all();

        Reservation::query()
            ->where('email', $this->email)
            ->where($unclaimed)
            ->update($update);

        Order::query()
            ->where('email', $this->email)
            ->where($unclaimed)
            ->update($update);

        if ($guestOrderAddressIds) {
            Address::query()
                ->whereIn('address_id', $guestOrderAddressIds)
                ->where($unclaimed)
                ->update($update);
        }

        return true;
    }

    public function mailSendInvite(array $vars = []): void
    {
        $vars['invite_url'] ??= rescue(fn(): string => page_url('account.reset'), '', false).'/'.($vars['invite_code'] ?? '');

        $this->mailSend('igniter.user::mail.invite_customer', 'customer', $vars);
    }

    public function mailSendResetPasswordRequest(array $vars = []): void
    {
        $vars = array_merge([
            'reset_link' => null,
            'account_login_link' => null,
        ], $vars);

        $this->mailSend('igniter.user::mail.password_reset_request', 'customer', $vars);
    }

    public function mailSendResetPassword(array $vars = []): void
    {
        $vars = array_merge([
            'account_login_link' => null,
        ], $vars);

        $this->mailSend('igniter.user::mail.password_reset', 'customer', $vars);
    }

    /**
     * Sends the registration mails once the email address is verified. The welcome
     * mail tells the customer they can log in, so a customer awaiting approval gets
     * it when an admin approves the account instead (see approveByAdmin()).
     */
    public function mailSendRegistration(array $vars = []): void
    {
        $vars = array_merge(['account_login_link' => null], $vars);

        if ($this->is_activated) {
            $this->mailSendRegistrationWelcome($vars);
        }

        if (in_array('admin', $this->registrationEmailRecipients())) {
            $this->mailSend('igniter.user::mail.registration_alert', 'admin', $vars);
        }
    }

    protected function mailSendRegistrationWelcome(array $vars): void
    {
        if (in_array('customer', $this->registrationEmailRecipients())) {
            $this->mailSend('igniter.user::mail.registration', 'customer', $vars);
        }
    }

    protected function registrationEmailRecipients(): array
    {
        $settingRegistrationEmail = setting('registration_email');

        return is_array($settingRegistrationEmail) ? $settingRegistrationEmail : [];
    }

    /**
     * Sends the email verification mail with a new verification link.
     *
     * @param Closure(string): string $linkBuilder Builds the verification link from the code.
     */
    public function sendEmailVerification(Closure $linkBuilder): void
    {
        $this->mailSendEmailVerification([
            'account_activation_link' => $linkBuilder($this->generateEmailVerificationCode()),
        ]);
    }

    public function mailSendEmailVerification(array $data): void
    {
        $data = array_merge([
            'account_activation_link' => null,
        ], $data);

        $this->mailSend('igniter.user::mail.activation', 'customer', $data);
    }

    public function mailGetRecipients($type): array
    {
        return match ($type) {
            'customer' => [
                [$this->email, $this->full_name],
            ],
            'admin' => [
                [setting('site_email'), setting('site_name')],
            ],
            default => [],
        };
    }

    public function mailGetData(): array
    {
        $model = $this->fresh();

        return array_merge($model->toArray(), [
            'customer' => $model,
            'full_name' => $model->full_name,
            'email' => $model->email,
        ]);
    }

    #[Override]
    public function register(array $attributes, $activate = false): self
    {
        $model = new self;
        $model->fill($attributes);
        $model->save();

        return $model;
    }

    public function receivesBroadcastNotificationsOn(): string
    {
        return 'main.users.'.$this->getKey();
    }

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'password' => 'hashed',
            'address_id' => 'integer',
            'customer_group_id' => 'integer',
            'newsletter' => 'boolean',
            'status' => 'boolean',
            'is_activated' => 'boolean',
            'last_login' => 'datetime',
            'invited_at' => 'datetime',
            'activated_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'email_verification_sent_at' => 'datetime',
            'reset_time' => 'datetime',
        ];
    }
}
