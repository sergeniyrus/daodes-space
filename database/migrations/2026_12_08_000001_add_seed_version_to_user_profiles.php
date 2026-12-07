<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_profiles') && !Schema::hasColumn('user_profiles', 'seed_version')) {
            Schema::table('user_profiles', function (Blueprint $table) {
                $table->unsignedSmallInteger('seed_version')->default(1);
            });
        }
    }

    public function down(): void
    {
        // Keep version metadata during rollback; it prevents old clients from
        // silently interpreting a v2 public key with the legacy derivation.
    }
};
