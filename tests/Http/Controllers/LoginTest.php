<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Http\Controllers;

use Igniter\Flame\Exception\FlashException;
use Igniter\Local\Models\Location;
use Igniter\System\Mail\AnonymousTemplateMailable;
use Igniter\System\Models\Country;
use Igniter\User\Auth\UserProvider;
use Igniter\User\Facades\AdminAuth;
use Igniter\User\Http\Controllers\Login;
use Igniter\User\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

beforeEach(function(): void {
    $this->route = new Route('GET', 'login', ['as' => 'igniter.admin.login']);
    $this->route->parameters = ['slug' => ''];
});

it('loads initial setup page if no user exists', function(): void {
    withoutAdminUsers();

    AdminAuth::shouldReceive('isLogged')->andReturnFalse();
    AdminAuth::shouldReceive('isImpersonator')->andReturnFalse();
    AdminAuth::shouldReceive('getUser')->andReturnNull();
    request()->setRouteResolver(fn() => $this->route);

    $response = (new Login)->index();

    expect($response)->toBeString()
        ->and($response)->toContain(lang('igniter.user::default.login.text_initial_setup_title'));
});

it('creates super admin account and updates default location details successfully', function(): void {
    withoutAdminUsers();
    setInstallDatabasePassword('db-secret');

    request()->request->add([
        'database_password' => 'db-secret',
        'name' => 'Test Admin',
        'email' => 'test@example.com',
        'password' => 'Pa$$w0rd!',
        'password_confirm' => 'Pa$$w0rd!',
        'restaurant_name' => 'Test Restaurant',
        'restaurant_email' => 'test@restaurant.com',
        'telephone' => '1234567890',
        'address_1' => '123 Test St',
        'city' => 'Test City',
        'state' => 'Test State',
        'postcode' => '12345',
        'country_id' => '111',
    ]);
    AdminAuth::shouldReceive('getProvider')->once()->andReturn($userProvider = mock(UserProvider::class));
    $userProvider->shouldReceive('register')->once();

    $response = (new Login)->onCompleteSetup();

    Country::clearDefaultModel();
    $defaultLocation = Location::getDefault();
    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and($defaultLocation)->not->toBeNull()
        ->and($defaultLocation->location_name)->toBe('Test Restaurant')
        ->and($defaultLocation->location_email)->toBe('test@restaurant.com')
        ->and($defaultLocation->location_telephone)->toBe('1234567890')
        ->and($defaultLocation->location_address_1)->toBe('123 Test St')
        ->and($defaultLocation->location_city)->toBe('Test City')
        ->and($defaultLocation->location_state)->toBe('Test State')
        ->and($defaultLocation->location_postcode)->toBe('12345')
        ->and($defaultLocation->location_country_id)->toBe(111)
        ->and(Country::getDefaultKey())->toBe(111);
});

it('throws exception if user exists when completing initial setup', function(): void {
    User::factory()->create();
    setInstallDatabasePassword('db-secret');

    request()->request->add([
        'database_password' => 'db-secret',
        'name' => 'Test Admin',
        'email' => 'test@example.com',
        'password' => 'Pa$$w0rd!',
        'password_confirm' => 'Pa$$w0rd!',
        'restaurant_name' => 'Test Restaurant',
        'restaurant_email' => 'test@restaurant.com',
        'telephone' => '',
        'address_1' => '123 Test St',
        'city' => '',
        'state' => '',
        'postcode' => '12345',
        'country_id' => '111',
    ]);

    expect(fn(): RedirectResponse => (new Login)->onCompleteSetup())
        ->toThrow(FlashException::class, lang('igniter.user::default.login.alert_super_admin_already_exists'));
});

it('throws exception if validation fails when completing initial setup', function(): void {
    setInstallDatabasePassword('db-secret');
    request()->request->add([
        'database_password' => 'db-secret',
        'name' => 'Test Admin',
    ]);

    AdminAuth::shouldReceive('getProvider')->never();

    (new Login)->onCompleteSetup();
});

it('loads login page if not logged in', function(): void {
    $this->route->action = [];
    request()->setRouteResolver(fn() => $this->route);

    $response = (new Login)->index();

    expect($response)->toBeInstanceOf(RedirectResponse::class);
});

it('redirects to dashboard if already logged in', function(): void {
    AdminAuth::shouldReceive('isLogged')->andReturnTrue();
    AdminAuth::shouldReceive('isImpersonator')->andReturnFalse();
    AdminAuth::shouldReceive('check')->andReturnTrue();
    request()->setRouteResolver(fn() => $this->route);

    $response = (new Login)->index();

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and((new Login)->checkUser())->toBeTrue();
});

it('renders login view if not logged in and on login route', function(): void {
    request()->setRouteResolver(fn() => $this->route);
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();
    AdminAuth::shouldReceive('isImpersonator')->andReturnFalse();
    AdminAuth::shouldReceive('getUser')->andReturnNull();

    $response = (new Login)->index();

    expect($response)->toBeString();
});

it('renders reset password view', function(): void {
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();
    AdminAuth::shouldReceive('isImpersonator')->andReturnFalse();
    AdminAuth::shouldReceive('getUser')->andReturnNull();

    $response = (new Login)->reset();

    expect($response)->toBeString();
});

it('redirects reset password to dashboard if already logged in', function(): void {
    AdminAuth::shouldReceive('isLogged')->andReturnTrue();

    $response = (new Login)->reset();

    expect($response)->toBeInstanceOf(RedirectResponse::class);
});

it('resets password successfully', function(): void {
    Sleep::fake();
    Mail::fake();

    $user = User::factory()->create(['status' => true]);
    request()->request->set('email', $user->email);
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();

    $response = (new Login)->onRequestResetPassword();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and(flash()->messages()->first())->level->toBe('success')
        ->message->toBe(lang('igniter.user::default.reset.alert_reset_request_success'));

    Sleep::assertSleptTimes(1);
});

it('returns the same success response when requesting reset for unknown email', function(): void {
    Sleep::fake();

    request()->request->set('email', 'unknown@example.com');
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();

    $response = (new Login)->onRequestResetPassword();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and(flash()->messages()->first())->level->toBe('success')
        ->message->toBe(lang('igniter.user::default.reset.alert_reset_request_success'))
        ->and(User::query()->where('email', 'unknown@example.com')->exists())->toBeFalse();

    Sleep::assertSleptTimes(1);
});

it('fails to reset password with invalid code', function(): void {
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();
    AdminAuth::shouldReceive('isImpersonator')->andReturnFalse();
    request()->merge(['code' => 'invalid_code']);

    $response = (new Login)->reset();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and(flash()->messages()->first())->level->toBe('danger')
        ->message->toBe(lang('igniter.user::default.login.alert_failed_reset'));
});

it('logs in successfully with valid credentials', function(): void {
    $data = ['email' => 'test@example.com', 'password' => 'password'];
    request()->request->add($data);
    AdminAuth::shouldReceive('check')->andReturnFalse();
    AdminAuth::shouldReceive('attempt')->with($data, true)->andReturnTrue();

    $response = (new Login)->onLogin();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/dashboard');
});

it('logs in successfully with valid credentials and redirects to custom url', function(): void {
    $data = ['email' => 'test@example.com', 'password' => 'password'];
    request()->request->add($data);
    request()->merge(['redirect' => 'orders']);
    AdminAuth::shouldReceive('check')->andReturnFalse();
    AdminAuth::shouldReceive('attempt')->with($data, true)->andReturnTrue();

    $response = (new Login)->onLogin();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/orders');
});

it('logs in to the dashboard, not to an intended storefront page', function(string $intended, string $expected): void {
    $data = ['email' => 'test@example.com', 'password' => 'password'];
    request()->request->add($data);
    AdminAuth::shouldReceive('check')->andReturnFalse();
    AdminAuth::shouldReceive('attempt')->with($data, true)->andReturnTrue();
    redirect()->setIntendedUrl($intended);

    $response = (new Login)->onLogin();

    expect($response->getTargetUrl())->toBe($expected);
})->with([
    'storefront page' => ['http://localhost/register', 'http://localhost/admin/dashboard'],
    'admin page' => ['http://localhost/admin/orders', 'http://localhost/admin/orders'],
]);

it('fails to log in with invalid credentials', function(): void {
    $data = ['email' => 'test@example.com', 'password' => 'wrong_password'];
    request()->request->add($data);
    AdminAuth::shouldReceive('check')->andReturnFalse();
    AdminAuth::shouldReceive('attempt')->with($data, true)->andReturnFalse();

    $this->expectException(ValidationException::class);

    (new Login)->onLogin();
});

it('resets password successfully with valid code', function(): void {
    User::factory()->create([
        'reset_code' => User::hashResetCode('valid_code'),
        'reset_time' => now()->subMinutes(5),
    ]);
    $data = ['code' => 'valid_code', 'password' => 'Pa$$w0rd!!!', 'password_confirm' => 'Pa$$w0rd!!!'];
    request()->request->add($data);

    $response = (new Login)->onResetPassword();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and(flash()->messages()->first())->level->toBe('success')
        ->message->toBe(lang('igniter.user::default.login.alert_success_reset'));
});

it('resets password end to end using the code from the reset request', function(): void {
    Sleep::fake();
    Mail::fake();

    $user = User::factory()->create(['status' => true]);
    request()->request->set('email', $user->email);
    AdminAuth::shouldReceive('isLogged')->andReturnFalse();

    (new Login)->onRequestResetPassword();

    $resetLink = null;
    $mailedResetCode = null;
    Mail::assertQueued(AnonymousTemplateMailable::class, function($mailable) use (&$resetLink, &$mailedResetCode): bool {
        $resetLink = $mailable->viewData['reset_link'] ?? null;
        $mailedResetCode = $mailable->viewData['reset_code'] ?? null;

        return $mailable->getTemplateCode() === 'igniter.user::mail.admin_password_reset_request';
    });
    parse_str((string)parse_url((string)$resetLink, PHP_URL_QUERY), $query);
    $resetCode = $query['code'] ?? null;

    $storedCode = User::query()->whereKey($user->getKey())->value('reset_code');
    expect($resetCode)->toBeString()->toHaveLength(42)
        ->and($mailedResetCode)->toBe($resetCode)
        ->and($storedCode)->toBe(User::hashResetCode($resetCode));

    // The stored hash is not accepted as a reset code
    request()->request->replace(['code' => $storedCode, 'password' => 'Pa$$w0rd!!!', 'password_confirm' => 'Pa$$w0rd!!!']);
    expect(fn(): RedirectResponse => (new Login)->onResetPassword())->toThrow(ValidationException::class);

    request()->request->replace(['code' => $resetCode, 'password' => 'Pa$$w0rd!!!', 'password_confirm' => 'Pa$$w0rd!!!']);
    $response = (new Login)->onResetPassword();

    expect($response->getTargetUrl())->toBe('http://localhost/admin/login')
        ->and(Hash::check('Pa$$w0rd!!!', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->reset_code)->toBeNull();
});

it('resets password fails if code does not match', function(): void {
    User::factory()->create([
        'reset_code' => User::hashResetCode('valid_code'),
        'reset_time' => now()->subMinutes(5),
    ]);
    $data = ['code' => 'invalid_code', 'password' => 'Pa$$w0rd!!!', 'password_confirm' => 'Pa$$w0rd!!!'];
    request()->request->add($data);

    $this->expectException(ValidationException::class);

    (new Login)->onResetPassword();
});

it('does not count page loads towards the login rate limit', function(): void {
    Cache::flush();
    config(['igniter-auth.rateLimiter' => '2,1']);

    foreach (range(1, 4) as $attempt) {
        $this->get(route('igniter.admin.login'))->assertOk();
    }
});

it('limits login submissions', function(): void {
    Cache::flush();
    config(['igniter-auth.rateLimiter' => '2,1']);
    $submit = fn() => $this->post(route('igniter.admin.login'), [
        'email' => 'nobody@example.com',
        'password' => 'wrong_password',
    ], [
        'X-Requested-With' => 'XMLHttpRequest',
        'X-IGNITER-REQUEST-HANDLER' => 'onLogin',
    ]);

    $statuses = collect(range(1, 4))->map(fn() => $submit()->status());

    expect($statuses->first())->toBe(406)
        ->and($statuses->last())->toBe(429);
});

function setInstallDatabasePassword(string $password): void
{
    config(['database.connections.'.config('database.default').'.password' => $password]);
}

function validSetupInput(array $overrides = []): array
{
    return array_merge([
        'database_password' => 'db-secret',
        'name' => 'Test Admin',
        'email' => 'attacker@example.com',
        'password' => 'Pa$$w0rd!',
        'password_confirm' => 'Pa$$w0rd!',
        'restaurant_name' => 'Test Restaurant',
        'restaurant_email' => 'test@restaurant.com',
        'telephone' => '',
        'address_1' => '123 Test St',
        'city' => '',
        'state' => '',
        'postcode' => '12345',
        'country_id' => '111',
    ], $overrides);
}

it('refuses the initial setup without the database password', function(mixed $databasePassword): void {
    withoutAdminUsers();
    setInstallDatabasePassword('db-secret');
    request()->request->add(validSetupInput(['database_password' => $databasePassword]));
    AdminAuth::shouldReceive('getProvider')->never();

    expect((new Login)->onCompleteSetup())->toBeInstanceOf(RedirectResponse::class)
        ->and(session('admin_errors') ?? session('errors'))->toBe([
            'database_password' => [lang('igniter.user::default.login.alert_setup_database_password_invalid')],
        ])
        ->and(session()->getOldInput())->not->toHaveKey('database_password')
        ->and(session()->getOldInput('name'))->toBe('Test Admin')
        ->and(User::query()->exists())->toBeFalse();
})->with([
    'missing' => [null],
    'empty' => [''],
    'wrong' => ['wrong-secret'],
    'array' => [['db-secret']],
]);

it('refuses the initial setup when the database has no password', function(): void {
    withoutAdminUsers();
    setInstallDatabasePassword('');
    request()->request->add(validSetupInput(['database_password' => '']));
    AdminAuth::shouldReceive('getProvider')->never();

    expect(fn(): RedirectResponse => (new Login)->onCompleteSetup())
        ->toThrow(FlashException::class, lang('igniter.user::default.login.alert_setup_database_password_unset'));
});

it('creates a super admin through the setup form with the database password', function(): void {
    withoutAdminUsers();
    setInstallDatabasePassword('db-secret');

    $this->post(admin_url('login'), validSetupInput(), [
        'X-Requested-With' => 'XMLHttpRequest',
        'X-IGNITER-REQUEST-HANDLER' => 'onCompleteSetup',
    ]);

    expect(User::query()->where('email', 'attacker@example.com')->where('super_user', true)->exists())->toBeTrue();
});

it('shows a wrong database password under its field on the initial setup page', function(): void {
    withoutAdminUsers();
    setInstallDatabasePassword('db-secret');

    $this->from(admin_url('login'))
        ->post(admin_url('login'), validSetupInput(['database_password' => 'wrong-secret']), [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onCompleteSetup',
        ])
        ->assertJson(['X_IGNITER_REDIRECT' => admin_url('login')]);

    $this->get(admin_url('login'))
        ->assertOk()
        ->assertSee(lang('igniter.user::default.login.alert_setup_database_password_invalid'))
        ->assertDontSee('wrong-secret');

    expect(User::query()->exists())->toBeFalse();
});

it('shows the database password field on the initial setup page', function(): void {
    withoutAdminUsers();

    $this->get(admin_url('login'))
        ->assertOk()
        ->assertSee('name="database_password"', false);
});
