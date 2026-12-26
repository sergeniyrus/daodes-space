<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_calls') && !Schema::hasColumn('chat_calls', 'accepted_at')) {
            Schema::table('chat_calls', function (Blueprint $table) {
                $table->timestamp('accepted_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chat_calls') && Schema::hasColumn('chat_calls', 'accepted_at')) {
            Schema::table('chat_calls', function (Blueprint $table) {
                $table->dropColumn('accepted_at');
            });
        }
    }
};
