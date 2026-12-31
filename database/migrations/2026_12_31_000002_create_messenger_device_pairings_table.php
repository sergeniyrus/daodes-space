<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messenger_device_pairings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('authorized_device_uuid');
            $table->string('authorized_device_name', 120)->nullable();
            $table->string('authorized_device_public_key', 128);
            $table->char('join_capability_hash', 64);
            $table->string('account_public_key', 128);
            $table->string('join_nonce', 64);
            $table->string('status', 20)->default('created');
            $table->uuid('new_device_uuid')->nullable();
            $table->string('new_device_name', 120)->nullable();
            $table->string('new_device_public_key', 128)->nullable();
            $table->string('new_device_client_nonce', 64)->nullable();
            $table->char('proof_challenge_hash', 64)->nullable();
            $table->timestamp('proof_expires_at')->nullable();
            $table->char('device_proof_challenge_hash', 64)->nullable();
            $table->timestamp('device_proof_expires_at')->nullable();
            $table->timestamp('proof_consumed_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'status', 'expires_at'], 'messenger_pairings_user_status_expiry');
            $table->index(['status', 'expires_at'], 'messenger_pairings_status_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_device_pairings');
    }
};
