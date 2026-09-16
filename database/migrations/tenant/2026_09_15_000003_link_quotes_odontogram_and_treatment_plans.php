<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'tenant';

    public function up(): void
    {
        Schema::connection('tenant')->table('quotes', function (Blueprint $table) {
            $table->uuid('target_treatment_plan_id')->nullable()->after('patient_id')->index();
            $table->foreign('target_treatment_plan_id')->references('id')->on('treatment_plans')->nullOnDelete();
        });

        Schema::connection('tenant')->table('quote_items', function (Blueprint $table) {
            $table->uuid('odontogram_entry_id')->nullable()->after('clinical_plan_item_id')->index();
            $table->foreign('odontogram_entry_id')->references('id')->on('odontogram_entries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('quote_items', function (Blueprint $table) {
            $table->dropForeign(['odontogram_entry_id']);
            $table->dropColumn('odontogram_entry_id');
        });

        Schema::connection('tenant')->table('quotes', function (Blueprint $table) {
            $table->dropForeign(['target_treatment_plan_id']);
            $table->dropColumn('target_treatment_plan_id');
        });
    }
};
