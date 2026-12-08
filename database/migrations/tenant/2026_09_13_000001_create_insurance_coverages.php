<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->create('insurance_providers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::connection('tenant')->create('insurance_procedure_coverages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('insurance_provider_id');
            $table->uuid('procedure_id');
            $table->decimal('coverage_percentage', 5, 2)->default(0);
            $table->decimal('coverage_limit', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['insurance_provider_id', 'procedure_id'], 'insurance_procedure_unique');
            $table->foreign('insurance_provider_id')->references('id')->on('insurance_providers')->cascadeOnDelete();
            $table->foreign('procedure_id')->references('id')->on('procedures')->cascadeOnDelete();
        });
        Schema::connection('tenant')->table('quote_items', function (Blueprint $table) {
            $table->string('insurance_provider_name')->nullable()->after('total');
            $table->decimal('insurance_coverage', 12, 2)->default(0)->after('insurance_provider_name');
            $table->decimal('patient_responsibility', 12, 2)->default(0)->after('insurance_coverage');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('quote_items', fn (Blueprint $table) => $table->dropColumn(['insurance_provider_name', 'insurance_coverage', 'patient_responsibility']));
        Schema::connection('tenant')->dropIfExists('insurance_procedure_coverages');
        Schema::connection('tenant')->dropIfExists('insurance_providers');
    }
};
