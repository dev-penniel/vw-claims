<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use Database\Factories\DealershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dealership extends Model
{
    /** @use HasFactory<DealershipFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'slug',
        'city',
        'province',
        'region',
        'contact_name',
        'contact_email',
        'contact_phone',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BudgetAllocation::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    public function allocationFor(int $year): ?BudgetAllocation
    {
        return $this->allocations->firstWhere('year', $year)
            ?? $this->allocations()->where('year', $year)->first();
    }

    public function allocatedCents(int $year): int
    {
        return (int) ($this->allocationFor($year)?->allocated_cents ?? 0);
    }

    public function approvedExpenditureCents(int $year): int
    {
        return (int) $this->claims()
            ->forYear($year)
            ->approved()
            ->sum('expenditure_cents');
    }

    public function committedExpenditureCents(int $year): int
    {
        return (int) $this->claims()
            ->forYear($year)
            ->pending()
            ->sum('expenditure_cents');
    }

    public function remainingCents(int $year): int
    {
        return $this->allocatedCents($year)
            - $this->approvedExpenditureCents($year)
            - $this->committedExpenditureCents($year);
    }

    public function reimbursedCents(int $year): int
    {
        return (int) $this->claims()
            ->forYear($year)
            ->where('status', ClaimStatus::Paid->value)
            ->sum('approved_amount_cents');
    }

    public function outstandingReimbursementCents(int $year): int
    {
        return (int) $this->claims()
            ->forYear($year)
            ->where('status', ClaimStatus::Approved->value)
            ->sum('approved_amount_cents');
    }

    public function utilisationPercentage(int $year): float
    {
        $allocated = $this->allocatedCents($year);

        if ($allocated === 0) {
            return 0.0;
        }

        return round((($this->approvedExpenditureCents($year) + $this->committedExpenditureCents($year)) / $allocated) * 100, 1);
    }
}
