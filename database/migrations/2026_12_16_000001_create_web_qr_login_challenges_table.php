<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_qr_login_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('browser_session_hash', 64);
            $table->string('browser_name', 100)->nullable();
            $table->foreignId('approved_user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at')->index();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at'], 'web_qr_login_status_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_qr_login_challenges');
    }
};
