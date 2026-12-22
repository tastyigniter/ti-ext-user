<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Http\Controllers;

use Igniter\Flame\Exception\FlashException;
use Igniter\User\Http\Controllers\Users;
use Igniter\User\Models\User;
use Igniter\User\Models\UserRole;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\Gate as GateFacade;
use Mockery;

it('loads users page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.user.users'))
        ->assertOk();
});

it('loads users page with no superadmin', function(): void {
    $authGate = Mockery::mock(Gate::class);
    $authGate->shouldReceive('inspect')->with('Admin.Staffs')->andReturnSelf();
    $authGate->shouldReceive('allowed')->andReturnTrue();
    app()->instance(Gate::class, $authGate);
    $user = User::factory()->create();

    actingAsSuperUser($user)
        ->get(route('igniter.user.users'))
        ->assertOk();
});

it('loads create user page', function(): void {
    actingAsSuperUser()
        ->get(route('igniter.user.users', ['slug' => 'create']))
        ->assertOk();
});

it('loads edit user page', function(): void {
    $user = User::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.user.users', ['slug' => 'edit/'.$user->getKey()]))
        ->assertOk();
});

it('loads current user account page', function(): void {
    $user = User::factory()->superUser()->create();

    actingAsSuperUser($user)
        ->get(route('igniter.user.users', ['slug' => 'account']))
        ->assertOk();
});

it('loads user preview page', function(): void {
    $user = User::factory()->create();

    actingAsSuperUser()
        ->get(route('igniter.user.users', ['slug' => 'preview/'.$user->getKey()]))
        ->assertOk();
});

it('creates user when send invite is checked and missing password', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.user.users', ['slug' => 'create']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
                'send_invite' => 1,
                'groups' => [1],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(User::query()
        ->where('email', 'user@example.com')
        ->where('name', 'John Doe')
        ->whereNull('password')
        ->whereNotNull('reset_code')
        ->exists(),
    )->toBeTrue();
});

it('creates user when send invite is unchecked and password provided', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.user.users', ['slug' => 'create']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
                'send_invite' => 0,
                'password' => 'Pa$$w0rd!',
                'password_confirm' => 'Pa$$w0rd!',
                'groups' => [1],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(User::query()
        ->where('email', 'user@example.com')
        ->where('name', 'John Doe')
        ->whereNotNull('password')
        ->whereNull('reset_code')
        ->exists(),
    )->toBeTrue();
});

it('does not create user when send invite is unchecked or password is missing', function(): void {
    actingAsSuperUser()
        ->post(route('igniter.user.users', ['slug' => 'create']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
                'groups' => [1],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertSee('The send invite field must be present.');

    actingAsSuperUser()
        ->post(route('igniter.user.users', ['slug' => 'create']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
                'send_invite' => 0,
                'groups' => [1],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ])
        ->assertSee('The Password field is required when send invite is declined.');
});

it('updates user', function(): void {
    $user = User::factory()->create();

    actingAsSuperUser()
        ->patch(route('igniter.user.users', ['slug' => 'edit/'.$user->getKey()]), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
                'groups' => [1],
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(User::where('email', 'user@example.com')->where('name', 'John Doe')->exists())->toBeTrue();
});

it('updates current user and redirects user when email changes', function(): void {
    $user = User::factory()->create();

    actingAsSuperUser($user)
        ->patch(route('igniter.user.users', ['slug' => 'account']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => 'user@example.com',
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(User::where('email', 'user@example.com')->where('name', 'John Doe')->exists())->toBeTrue();
});

it('updates current user and redirects user when users changes', function(): void {
    $user = User::factory()->superUser()->create();

    actingAsSuperUser($user)
        ->patch(route('igniter.user.users', ['slug' => 'account']), [
            'User' => [
                'name' => 'John Doe',
                'username' => 'johndoe',
                'email' => $user->email,
            ],
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect(User::where('username', 'johndoe')->where('name', 'John Doe')->exists())->toBeTrue();
});

it('deletes user', function(): void {
    $user = User::factory()->create();

    actingAsSuperUser()
        ->post(route('igniter.user.users', ['slug' => 'edit/'.$user->getKey()]), [], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(User::find($user->getKey()))->toBeNull();
});

it('bulk deletes users', function(): void {
    $users = User::factory()->count(5)->create();
    $userIds = $users->pluck('user_id')->all();

    actingAsSuperUser()
        ->post(route('igniter.user.users'), [
            'checked' => $userIds,
        ], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(User::whereIn('user_id', $userIds)->exists())->toBeFalse();
});

it('throws exception when unauthorized to delete user', function(): void {
    $authGate = Mockery::mock(Gate::class);
    $authGate->shouldReceive('inspect')->with('Admin.DeleteStaffs')->andReturnSelf();
    $authGate->shouldReceive('allowed')->andReturnFalse();
    app()->instance(Gate::class, $authGate);

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(lang('igniter::admin.alert_user_restricted'));

    (new Users)->index_onDelete();
});

it('impersonates user successfully', function(): void {
    $authGate = Mockery::mock(Gate::class);
    $authGate->shouldReceive('inspect')->with('Admin.Impersonate')->andReturnSelf();
    $authGate->shouldReceive('allowed')->andReturnTrue();
    app()->instance(Gate::class, $authGate);
    $user = User::factory()->create(['name' => 'John Doe']);
    request()->request->set('recordId', $user->getKey());

    $controller = new Users;
    $controller->setUser(User::factory()->superUser()->create());
    $controller->onImpersonate('edit');

    expect(flash()->messages()->first())
        ->level->toBe('success')
        ->message->toBe(sprintf(lang('igniter.user::default.staff.alert_impersonate_success'), 'John Doe'));
});

it('does not allow a customer impersonation grant to authorize staff impersonation', function(): void {
    $role = UserRole::factory()->create([
        'permissions' => [
            'Admin.ImpersonateCustomers' => 1,
            'Admin.Staffs' => 1,
        ],
    ]);
    $attacker = User::factory()->create(['user_role_id' => $role->getKey()]);

    expect($attacker->hasPermission('Admin.Impersonate'))->toBeFalse()
        ->and(GateFacade::forUser($attacker)->allows('Admin.Impersonate'))->toBeFalse()
        ->and(GateFacade::forUser($attacker)->allows('Admin.ImpersonateCustomers'))->toBeTrue();
});

it('escapes the staff name in the impersonation message', function(): void {
    $authGate = Mockery::mock(Gate::class);
    $authGate->shouldReceive('inspect')->with('Admin.Impersonate')->andReturnSelf();
    $authGate->shouldReceive('allowed')->andReturnTrue();
    app()->instance(Gate::class, $authGate);
    $user = User::factory()->create(['name' => '<img src=x onerror=alert(1)>']);
    request()->request->set('recordId', $user->getKey());

    $controller = new Users;
    $controller->setUser(User::factory()->superUser()->create());
    $controller->onImpersonate('edit');

    expect(flash()->messages()->first()->message)
        ->not->toContain('<img')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('throws exception when unauthorized to impersonate user', function(): void {
    $user = User::factory()->create(['name' => 'John Doe']);
    $authGate = Mockery::mock(Gate::class);
    $authGate->shouldReceive('inspect')->with('Admin.Impersonate')->andReturnSelf();
    $authGate->shouldReceive('allowed')->andReturnFalse();
    app()->instance(Gate::class, $authGate);

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(lang('igniter.user::default.staff.alert_login_restricted'));

    (new Users)->onImpersonate('edit', $user->getKey());
});

it('does not let staff raise their own access from the account page', function(array $posted): void {
    $role = UserRole::factory()->create(['permissions' => ['Admin.Dashboard' => 1]]);
    $user = User::factory()->create(['super_user' => false, 'status' => true, 'user_role_id' => $role->getKey()]);

    $this->actingAs($user, 'igniter-admin')
        ->patch(route('igniter.user.users', ['slug' => 'account']), array_replace_recursive([
            'User' => ['name' => 'Changed Name', 'email' => $user->email, 'username' => $user->username],
        ], $posted), [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onSave',
        ]);

    expect($user->fresh())
        ->name->toBe('Changed Name')
        ->super_user->toBeFalse()
        ->user_role_id->toBe($role->getKey())
        ->status->toBeTrue();
})->with([
    'outside the form' => [['super_user' => 1, 'user_role_id' => 9999, 'status' => 0]],
    'inside the form' => [['User' => ['super_user' => 1, 'user_role_id' => 9999, 'status' => 0]]],
]);

it('does not bulk delete super users for other staff', function(): void {
    $role = UserRole::factory()->create(['permissions' => ['Admin.Staffs' => 1, 'Admin.DeleteStaffs' => 1]]);
    $user = User::factory()->create(['super_user' => false, 'status' => true, 'user_role_id' => $role->getKey()]);
    $superUser = User::factory()->superUser()->create();
    $staff = User::factory()->create(['super_user' => false]);

    $this->actingAs($user, 'igniter-admin')
        ->post(route('igniter.user.users'), ['checked' => [$superUser->getKey(), $staff->getKey()]], [
            'X-Requested-With' => 'XMLHttpRequest',
            'X-IGNITER-REQUEST-HANDLER' => 'onDelete',
        ]);

    expect(User::find($superUser->getKey()))->not->toBeNull()
        ->and(User::find($staff->getKey()))->toBeNull();
});
