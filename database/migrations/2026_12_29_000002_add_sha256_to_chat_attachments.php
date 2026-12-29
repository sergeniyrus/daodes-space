<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_uploads') && !Schema::hasColumn('chat_uploads', 'sha256')) {
            Schema::table('chat_uploads', function (Blueprint $table) {
                $table->char('sha256', 64)->nullable()->after('byte_size');
            });
        }

        if (Schema::hasTable('message_attachments') && !Schema::hasColumn('message_attachments', 'sha256')) {
            Schema::table('message_attachments', function (Blueprint $table) {
                $table->char('sha256', 64)->nullable()->after('byte_size');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('message_attachments') && Schema::hasColumn('message_attachments', 'sha256')) {
            Schema::table('message_attachments', function (Blueprint $table) {
                $table->dropColumn('sha256');
            });
        }

        if (Schema::hasTable('chat_uploads') && Schema::hasColumn('chat_uploads', 'sha256')) {
            Schema::table('chat_uploads', function (Blueprint $table) {
                $table->dropColumn('sha256');
            });
        }
    }
};
