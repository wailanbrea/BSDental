<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsuranceProcedureCoverage extends Model
{
    use HasUuids;

    protected $connection = 'tenant';

    protected $fillable = ['insurance_provider_id', 'procedure_id', 'coverage_percentage', 'coverage_limit'];

    protected function casts(): array
    {
        return ['coverage_percentage' => 'float', 'coverage_limit' => 'float'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(InsuranceProvider::class, 'insurance_provider_id');
    }

    public function procedure(): BelongsTo
    {
        return $this->belongsTo(Procedure::class);
    }
}
