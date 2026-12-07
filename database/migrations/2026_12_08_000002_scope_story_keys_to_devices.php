
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_story_keys')) {
            // Сначала сохраняем отдельный индекс для внешнего ключа.
            Schema::table('chat_story_keys', function (Blueprint $table) {
                $table->index('story_id', 'chat_story_keys_story_id_index');
            });

            // Теперь можно безопасно изменить уникальность.
            Schema::table('chat_story_keys', function (Blueprint $table) {
                $table->dropUnique('chat_story_keys_story_id_user_id_unique');

                $table->string('recipient_device_uuid', 64)
                    ->nullable()
                    ->after('user_id');

                $table->string('sender_device_uuid', 64)
                    ->nullable()
                    ->after('recipient_device_uuid');

                $table->unique(
                    ['story_id', 'recipient_device_uuid'],
                    'chat_story_keys_story_device_unique'
                );
            });
        }

        if (Schema::hasTable('chat_channel_story_keys')) {
            Schema::table('chat_channel_story_keys', function (Blueprint $table) {
                $table->index(
                    'story_id',
                    'chat_channel_story_keys_story_id_index'
                );
            });

            Schema::table('chat_channel_story_keys', function (Blueprint $table) {
                $table->dropUnique(
                    'chat_channel_story_keys_story_id_user_id_unique'
                );

                $table->string('recipient_device_uuid', 64)
                    ->nullable()
                    ->after('user_id');

                $table->string('sender_device_uuid', 64)
                    ->nullable()
                    ->after('recipient_device_uuid');

                $table->unique(
                    ['story_id', 'recipient_device_uuid'],
                    'chat_channel_story_keys_story_device_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chat_channel_story_keys')) {
            Schema::table('chat_channel_story_keys', function (Blueprint $table) {
                $table->dropUnique(
                    'chat_channel_story_keys_story_device_unique'
                );

                $table->dropColumn([
                    'recipient_device_uuid',
                    'sender_device_uuid',
                ]);

                $table->unique(['story_id', 'user_id']);
            });
        }

        if (Schema::hasTable('chat_story_keys')) {
            Schema::table('chat_story_keys', function (Blueprint $table) {
                $table->dropUnique(
                    'chat_story_keys_story_device_unique'
                );

                $table->dropColumn([
                    'recipient_device_uuid',
                    'sender_device_uuid',
                ]);

                $table->unique(['story_id', 'user_id']);
            });
        }
    }
};
