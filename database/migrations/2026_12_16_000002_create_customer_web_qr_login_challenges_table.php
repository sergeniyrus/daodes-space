<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_web_qr_login_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('browser_secret_hash', 64);
            $table->string('browser_name', 100)->nullable();
            $table->boolean('remember')->default(false);
            $table->foreignId('approved_customer_id')->nullable()
                ->constrained('customers')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at')->index();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at'], 'customer_web_qr_status_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_web_qr_login_challenges');
    }
};
