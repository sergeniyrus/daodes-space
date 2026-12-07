<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });

        if (!Schema::hasColumn('chat_user', 'folder_id')) {
            Schema::table('chat_user', function (Blueprint $table) {
                $table->unsignedBigInteger('folder_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chat_user', 'folder_id')) {
            Schema::table('chat_user', function (Blueprint $table) {
                $table->dropIndex(['folder_id']);
                $table->dropColumn('folder_id');
            });
        }
        Schema::dropIfExists('chat_folders');
    }
};
