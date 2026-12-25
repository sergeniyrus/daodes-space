<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $table) {
            $table->unsignedBigInteger('messenger_sync_sequence')->default(0);
        });

        Schema::table('chat_user', function (Blueprint $table) {
            $table->unsignedBigInteger('sync_joined_sequence')->default(0);
        });

        Schema::create('messenger_sync_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sequence');
            $table->string('event_type', 64);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['chat_id', 'sequence'], 'messenger_sync_chat_sequence_unique');
            $table->index(['chat_id', 'event_type', 'sequence'], 'messenger_sync_chat_type_sequence_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_sync_events');

        Schema::table('chat_user', function (Blueprint $table) {
            $table->dropColumn('sync_joined_sequence');
        });

        Schema::table('chats', function (Blueprint $table) {
            $table->dropColumn('messenger_sync_sequence');
        });
    }
};
