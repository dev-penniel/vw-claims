<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use Database\Factories\ClaimFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    /** @use HasFactory<ClaimFactory> */
    use HasFactory;

    protected $fillable = [
        'reference',
        'dealership_id',
        'user_id',
        'activity_category_id',
        'title',
        'description',
        'event_date',
        'supplier_name',
        'supplier_contact',
        'expenditure_cents',
        'reimbursement_percentage',
        'expected_reimbursement_cents',
        'approved_amount_cents',
        'status',
        'decision_notes',
        'reviewed_by',
        'submitted_at',
        'reviewed_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'status' => ClaimStatus::class,
            'expenditure_cents' => 'integer',
            'reimbursement_percentage' => 'integer',
            'expected_reimbursement_cents' => 'integer',
            'approved_amount_cents' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function dealership(): BelongsTo
    {
        return $this->belongsTo(Dealership::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ClaimComment::class)->oldest();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClaimActivity::class)->latest();
    }

    public function scopeForDealership($query, int $dealershipId)
    {
        return $query->where('dealership_id', $dealershipId);
    }

    public function scopeForYear($query, int $year)
    {
        return $query->whereYear('event_date', $year);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', [
            ClaimStatus::Submitted->value,
            ClaimStatus::UnderReview->value,
            ClaimStatus::InfoRequested->value,
        ]);
    }

    public function scopeApproved($query)
    {
        return $query->whereIn('status', [
            ClaimStatus::Approved->value,
            ClaimStatus::Paid->value,
        ]);
    }

    public function belongsToDealership(int $dealershipId): bool
    {
        return $this->dealership_id === $dealershipId;
    }

    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    public function reimbursementAmount(): int
    {
        return $this->approved_amount_cents ?? $this->expected_reimbursement_cents;
    }

    public function documentsOfType(string $type): Collection
    {
        return $this->documents->where('type', $type);
    }

    /**
     * A claim may be re-submitted after VWSA requests more information.
     */
    public function canBeResubmitted(): bool
    {
        return $this->status === ClaimStatus::InfoRequested;
    }
}
