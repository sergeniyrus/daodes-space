<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'keyword')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('keyword', 255)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // Keep nullable: Seed V2 accounts do not use this legacy field.
    }
};
