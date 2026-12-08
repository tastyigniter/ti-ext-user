<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'email_verified_at')) {
            Schema::table('customers', function(Blueprint $table): void {
                $table->dateTime('email_verified_at')->nullable();
                $table->dateTime('email_verification_sent_at')->nullable();
            });

            // Customers that exist before email verification was introduced
            // are treated as verified, so none of them is locked out.
            DB::table('customers')->update([
                'email_verified_at' => DB::raw('COALESCE(activated_at, created_at)'),
            ]);
            DB::table('customers')->whereNull('email_verified_at')->update([
                'email_verified_at' => now(),
            ]);

            // Activation codes are now stored as sha256 hashes. Codes issued before
            // this change were stored in plain text and can no longer be checked,
            // so they are cleared. Customers can request a new verification link.
            DB::table('customers')->whereNotNull('activation_code')->update(['activation_code' => null]);
            DB::table('admin_users')->whereNotNull('activation_code')->update(['activation_code' => null]);
        }
    }
};
