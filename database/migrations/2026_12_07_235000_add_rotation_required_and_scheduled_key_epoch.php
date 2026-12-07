<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('chat_key_epochs', 'rotation_required')) {
            Schema::table('chat_key_epochs', function (Blueprint $table) {
                $table->boolean('rotation_required')->default(false)->after('current_epoch');
            });
        }

        if (!Schema::hasColumn('chat_scheduled_messages', 'key_epoch')) {
            Schema::table('chat_scheduled_messages', function (Blueprint $table) {
                $table->unsignedInteger('key_epoch')->default(1)->after('nonce');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_scheduled_messages', 'key_epoch')) {
            Schema::table('chat_scheduled_messages', function (Blueprint $table) {
                $table->dropColumn('key_epoch');
            });
        }

        if (Schema::hasColumn('chat_key_epochs', 'rotation_required')) {
            Schema::table('chat_key_epochs', function (Blueprint $table) {
                $table->dropColumn('rotation_required');
            });
        }
    }
};
