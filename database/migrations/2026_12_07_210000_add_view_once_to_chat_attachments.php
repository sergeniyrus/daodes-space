<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('messages') && !Schema::hasColumn('messages', 'view_once')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->boolean('view_once')->default(false)->after('message_type');
            });
        }

        if (!Schema::hasTable('message_attachment_views')) {
            Schema::create('message_attachment_views', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attachment_id')->constrained('message_attachments')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('viewed_at');
                $table->timestamps();

                $table->unique(['attachment_id', 'user_id']);
                $table->index(['user_id', 'viewed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message_attachment_views');

        if (Schema::hasTable('messages') && Schema::hasColumn('messages', 'view_once')) {
            Schema::table('messages', function (Blueprint $table) {
                $table->dropColumn('view_once');
            });
        }
    }
};
