<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('messages', 'key_epoch')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->unsignedInteger('key_epoch')->default(1)->after('chat_id');
            });
        }

        if (!Schema::hasColumn('chat_device_keys', 'key_epoch')) {
            Schema::table('chat_device_keys', function (Blueprint $table) {
                $table->unsignedInteger('key_epoch')->default(1)->after('chat_id');
            });
        }

        Schema::table('chat_device_keys', function (Blueprint $table) {
            $table->dropUnique('chat_device_keys_chat_id_device_id_unique');
            $table->unique(['chat_id', 'device_id', 'key_epoch'], 'chat_device_keys_chat_device_epoch_unique');
            $table->index(['chat_id', 'key_epoch'], 'chat_device_keys_chat_epoch_index');
        });

        if (!Schema::hasTable('chat_key_epochs')) {
            Schema::create('chat_key_epochs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('chat_id')->unique()->constrained()->cascadeOnDelete();
                $table->unsignedInteger('current_epoch')->default(1);
                $table->timestamps();
            });
        }

        $chatIds = DB::table('chat_device_keys')->distinct()->pluck('chat_id');
        foreach ($chatIds as $chatId) {
            DB::table('chat_key_epochs')->updateOrInsert(
                ['chat_id' => $chatId],
                ['current_epoch' => 1, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_key_epochs');

        if (Schema::hasColumn('chat_device_keys', 'key_epoch')) {
            Schema::table('chat_device_keys', function (Blueprint $table) {
                $table->dropIndex('chat_device_keys_chat_epoch_index');
                $table->dropUnique('chat_device_keys_chat_device_epoch_unique');
                $table->dropColumn('key_epoch');
                $table->unique(['chat_id', 'device_id']);
            });
        }

        if (Schema::hasColumn('messages', 'key_epoch')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropColumn('key_epoch');
            });
        }
    }
};
