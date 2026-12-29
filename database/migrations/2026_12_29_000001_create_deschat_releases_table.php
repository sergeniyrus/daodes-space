<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deschat_releases', function (Blueprint $table) {
            $table->id();
            $table->string('version', 32)->unique();
            $table->unsignedInteger('version_code')->unique();
            $table->string('title', 255);
            $table->longText('description')->nullable();
            $table->string('ipfs_cid', 128);
            $table->string('release_notes_cid', 128);
            $table->char('apk_sha256', 64);
            $table->unsignedBigInteger('apk_size');
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'version_code'], 'deschat_releases_active_version_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deschat_releases');
    }
};
