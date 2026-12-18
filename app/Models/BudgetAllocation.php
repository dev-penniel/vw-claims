<?php

namespace App\Models;

use Database\Factories\BudgetAllocationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetAllocation extends Model
{
    /** @use HasFactory<BudgetAllocationFactory> */
    use HasFactory;

    protected $fillable = [
        'dealership_id',
        'year',
        'allocated_cents',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'allocated_cents' => 'integer',
        ];
    }

    public function dealership(): BelongsTo
    {
        return $this->belongsTo(Dealership::class);
    }
}
