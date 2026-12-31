<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    /**
     * Remove durable QR secret envelopes.
     *
     * Ciphertext and nonce values are intentionally discarded: new QR
     * transfers use the dedicated volatile Redis relay and must never be
     * retained in the SQL challenge table.
     */
    public function up(): void
    {
        $columns = [];

        foreach (['encrypted_account_secret', 'account_secret_nonce'] as $column) {
            if (Schema::hasColumn('web_qr_login_challenges', $column)) {
                $columns[] = $column;
            }
        }

        if ($columns !== []) {
            Schema::table('web_qr_login_challenges', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }

    /**
     * Restore the legacy columns empty; discarded ciphertext is not recoverable.
     */
    public function down(): void
    {
        $columns = [];

        if (!Schema::hasColumn('web_qr_login_challenges', 'encrypted_account_secret')) {
            $columns[] = 'encrypted_account_secret';
        }

        if (!Schema::hasColumn('web_qr_login_challenges', 'account_secret_nonce')) {
            $columns[] = 'account_secret_nonce';
        }

        if ($columns !== []) {
            Schema::table('web_qr_login_challenges', function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    if ($column === 'encrypted_account_secret') {
                        $table->string($column, 128)->nullable();
                    } elseif ($column === 'account_secret_nonce') {
                        $table->string($column, 64)->nullable();
                    }
                }
            });
        }
    }
};
