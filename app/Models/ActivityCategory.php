<?php

namespace App\Models;

use Database\Factories\ActivityCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityCategory extends Model
{
    /** @use HasFactory<ActivityCategoryFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'reimbursement_percentage',
        'submission_window_days',
        'requires_invoice',
        'requires_proof_of_payment',
        'requires_photos',
        'requires_screenshot',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'reimbursement_percentage' => 'integer',
            'submission_window_days' => 'integer',
            'requires_invoice' => 'boolean',
            'requires_proof_of_payment' => 'boolean',
            'requires_photos' => 'boolean',
            'requires_screenshot' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(Claim::class);
    }

    /**
     * @return array<int, string>
     */
    public function requiredDocumentTypes(): array
    {
        $types = [];

        if ($this->requires_invoice) {
            $types[] = ClaimDocument::TYPE_INVOICE;
        }

        if ($this->requires_proof_of_payment) {
            $types[] = ClaimDocument::TYPE_PROOF_OF_PAYMENT;
        }

        if ($this->requires_photos) {
            $types[] = ClaimDocument::TYPE_PHOTO;
        }

        if ($this->requires_screenshot) {
            $types[] = ClaimDocument::TYPE_SCREENSHOT;
        }

        return $types;
    }

    /**
     * @return array<int, string>
     */
    public function requiredDocumentLabels(): array
    {
        return array_map(
            fn (string $type) => ClaimDocument::typeLabels()[$type],
            $this->requiredDocumentTypes(),
        );
    }
}
