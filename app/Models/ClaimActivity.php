<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClaimActivity extends Model
{
    protected $fillable = [
        'claim_id',
        'user_id',
        'type',
        'description',
        'from_status',
        'to_status',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(
        Claim $claim,
        ?User $user,
        string $type,
        string $description,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        array $meta = [],
    ): self {
        return $claim->activities()->create([
            'user_id' => $user?->id,
            'type' => $type,
            'description' => $description,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'meta' => $meta ?: null,
        ]);
    }
}
