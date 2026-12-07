<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_device_keys')) {
            return;
        }

        Schema::create('chat_device_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained('chat_devices')->cascadeOnDelete();
            $table->text('encrypted_key');
            $table->string('nonce', 128);
            $table->string('sender_public_key', 128);
            $table->timestamps();

            $table->unique(['chat_id', 'device_id']);
            $table->index(['chat_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_device_keys');
    }
};
