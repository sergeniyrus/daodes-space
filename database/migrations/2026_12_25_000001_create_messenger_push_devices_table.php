<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messenger_push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('device_uuid');
            $table->string('token_hash', 64)->unique();
            $table->text('push_token');
            $table->string('platform', 16)->default('android');
            $table->string('device_name', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_uuid'], 'messenger_push_user_device_unique');
            $table->index(['user_id', 'is_active'], 'messenger_push_user_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_push_devices');
    }
};
