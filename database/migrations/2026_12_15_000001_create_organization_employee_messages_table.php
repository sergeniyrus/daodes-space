<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('organization_employee_messages')) {
            Schema::create('organization_employee_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('organization_employees')->cascadeOnDelete();
                $table->text('body');
                $table->timestamps();
                $table->index(['organization_id','id'],'org_employee_messages_org_id_index');
            });
        }
    }
    public function down(): void { Schema::dropIfExists('organization_employee_messages'); }
};
