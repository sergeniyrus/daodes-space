<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_qr_login_challenges', function (Blueprint $table) {
            $table->string('browser_public_key', 128)->nullable()->after('browser_name');
            $table->string('encrypted_account_secret', 128)->nullable()->after('browser_public_key');
            $table->string('account_secret_nonce', 64)->nullable()->after('encrypted_account_secret');
        });
    }

    public function down(): void
    {
        Schema::table('web_qr_login_challenges', function (Blueprint $table) {
            $table->dropColumn([
                'browser_public_key',
                'encrypted_account_secret',
                'account_secret_nonce',
            ]);
        });
    }
};
