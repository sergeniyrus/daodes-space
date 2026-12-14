<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('employee_mobile_activation_challenges')) {
            return;
        }

        Schema::create('employee_mobile_activation_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('organization_employees')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('phone', 20);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'organization_id', 'created_at'], 'emp_mob_act_rate_idx');
            $table->index(['phone', 'created_at'], 'emp_mob_act_phone_idx');
        });
    }

    public function down(): void
    {
        // Intentionally retained: challenge history may be needed for audit.
    }
};
