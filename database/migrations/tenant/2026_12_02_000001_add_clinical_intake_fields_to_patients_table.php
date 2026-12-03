<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The database connection that should be used by the migration.
     */
    protected $connection = 'tenant';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('tenant')->table('patients', function (Blueprint $table) {
            if (! Schema::connection('tenant')->hasColumn('patients', 'neighborhood')) {
                $table->string('neighborhood', 150)->nullable()->after('address');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'marital_status')) {
                $table->string('marital_status', 50)->nullable()->after('gender');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'nationality')) {
                $table->string('nationality', 100)->nullable()->after('marital_status');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'birth_place')) {
                $table->string('birth_place', 150)->nullable()->after('birth_date');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'ethnicity')) {
                $table->string('ethnicity', 100)->nullable()->after('occupation');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'education_level')) {
                $table->string('education_level', 100)->nullable()->after('ethnicity');
            }
            if (! Schema::connection('tenant')->hasColumn('patients', 'chief_complaint')) {
                $table->text('chief_complaint')->nullable()->after('notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('tenant')->table('patients', function (Blueprint $table) {
            $columns = array_filter([
                'neighborhood',
                'marital_status',
                'nationality',
                'birth_place',
                'ethnicity',
                'education_level',
                'chief_complaint',
            ], fn (string $col) => Schema::connection('tenant')->hasColumn('patients', $col));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
