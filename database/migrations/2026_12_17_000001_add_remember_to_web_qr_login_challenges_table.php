<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('web_qr_login_challenges', function (Blueprint $table) {
            $table->boolean('remember')->default(true)->after('browser_name');
        });
    }

    public function down(): void
    {
        Schema::table('web_qr_login_challenges', function (Blueprint $table) {
            $table->dropColumn('remember');
        });
    }
};
