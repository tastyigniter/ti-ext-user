<?php

declare(strict_types=1);

namespace Igniter\User\Console\Commands;

use Igniter\User\Auth\Models\User as AuthUser;
use Igniter\User\Models\Customer;
use Igniter\User\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Finds accounts whose stored password is a hash of an empty string, clears the
 * password and revokes their API tokens and remember-me sessions.
 *
 * Before 4.x security fixes, saving the customer profile with the password
 * fields left empty stored a hash of ''. Sign-in now refuses those hashes, but
 * API tokens issued from them before the fix stay valid until revoked. Owners
 * of the affected accounts set a new password with the password reset.
 */
#[Description('Clear passwords set to an empty string and revoke the sessions of those accounts')]
#[Signature('igniter:user-clear-empty-passwords
        {--dry-run : Only report the affected accounts}')]
class ClearEmptyPasswordsCommand extends Command
{
    public function handle(): int
    {
        $dryRun = (bool)$this->option('dry-run');
        $total = 0;

        foreach ([Customer::class => 'customer', User::class => 'staff'] as $modelClass => $label) {
            $affected = 0;

            $modelClass::query()
                ->whereNotNull('password')
                ->where('password', '<>', '')
                ->chunkById(200, function($models) use (&$affected, $dryRun, $label): void {
                    /** @var AuthUser $model */
                    foreach ($models as $model) {
                        $hash = (string)$model->getAuthPassword();
                        if (!str_starts_with($hash, '$') || !password_verify('', $hash)) {
                            continue;
                        }

                        $affected++;
                        $this->line(sprintf('%s #%s %s', $label, $model->getKey(), $model->email));

                        if ($dryRun) {
                            continue;
                        }

                        $model->tokens()->delete();
                        $model->newQuery()->whereKey($model->getKey())->update([
                            $model->getAuthPasswordName() => null,
                            'remember_token' => null,
                        ]);
                    }
                }, $modelClass::make()->getKeyName());

            $total += $affected;
        }

        $this->info(sprintf(
            $dryRun ? '%d account(s) have an empty password.' : '%d account(s) had an empty password cleared and their sessions revoked.',
            $total,
        ));

        return self::SUCCESS;
    }
}
