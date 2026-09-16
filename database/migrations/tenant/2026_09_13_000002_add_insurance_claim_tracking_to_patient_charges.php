<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('patient_charges', function (Blueprint $table): void {
            $table->string('insurance_claim_status', 30)->nullable()->index()->after('status');
            $table->string('insurance_claim_reference', 100)->nullable()->after('insurance_claim_status');
            $table->timestamp('insurance_submitted_at')->nullable()->index()->after('insurance_claim_reference');
            $table->timestamp('insurance_paid_at')->nullable()->after('insurance_submitted_at');
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('patient_charges', function (Blueprint $table): void {
            $table->dropIndex(['insurance_claim_status']);
            $table->dropIndex(['insurance_submitted_at']);
            $table->dropColumn([
                'insurance_claim_status',
                'insurance_claim_reference',
                'insurance_submitted_at',
                'insurance_paid_at',
            ]);
        });
    }
};
