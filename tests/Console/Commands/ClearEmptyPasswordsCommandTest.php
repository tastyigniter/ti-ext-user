<?php

declare(strict_types=1);

namespace Igniter\User\Tests\Console\Commands;

use Igniter\Api\Models\Token;
use Igniter\User\Models\Customer;
use Igniter\User\Models\User;
use Illuminate\Support\Facades\Hash;

function setStoredPassword($model, string $hash): void
{
    $model->newQuery()->whereKey($model->getKey())->update(['password' => $hash, 'remember_token' => 'remember-me']);
}

it('clears empty passwords and revokes tokens and sessions of those accounts', function(): void {
    $affected = Customer::factory()->create();
    setStoredPassword($affected, Hash::make(''));
    Token::createToken($affected, 'stolen', ['*']);

    $unaffected = Customer::factory()->create();
    setStoredPassword($unaffected, Hash::make('secret-password'));
    Token::createToken($unaffected, 'own', ['*']);

    $staff = User::factory()->create();
    setStoredPassword($staff, Hash::make(''));

    $legacy = Customer::factory()->create();
    setStoredPassword($legacy, sha1('legacy'));

    $this->artisan('igniter:user-clear-empty-passwords')
        ->expectsOutputToContain('customer #'.$affected->getKey())
        ->expectsOutputToContain('staff #'.$staff->getKey())
        ->expectsOutputToContain('2 account(s) had an empty password cleared')
        ->assertSuccessful();

    $affected->refresh();
    $unaffected->refresh();

    expect($affected->password)->toBeNull()
        ->and($affected->remember_token)->toBeNull()
        ->and($affected->tokens()->count())->toBe(0)
        ->and($staff->fresh()->password)->toBeNull()
        ->and(Hash::check('secret-password', $unaffected->password))->toBeTrue()
        ->and($unaffected->remember_token)->toBe('remember-me')
        ->and($unaffected->tokens()->count())->toBe(1)
        ->and($legacy->fresh()->password)->toBe(sha1('legacy'));
});

it('only reports affected accounts on a dry run', function(): void {
    $affected = Customer::factory()->create();
    setStoredPassword($affected, Hash::make(''));
    Token::createToken($affected, 'stolen', ['*']);

    $this->artisan('igniter:user-clear-empty-passwords', ['--dry-run' => true])
        ->expectsOutputToContain('1 account(s) have an empty password.')
        ->assertSuccessful();

    $affected->refresh();

    expect($affected->password)->not->toBeNull()
        ->and($affected->tokens()->count())->toBe(1);
});
