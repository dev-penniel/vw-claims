<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClaimDocument extends Model
{
    public const TYPE_INVOICE = 'invoice';

    public const TYPE_PROOF_OF_PAYMENT = 'proof_of_payment';

    public const TYPE_PHOTO = 'photo';

    public const TYPE_SCREENSHOT = 'screenshot';

    public const TYPE_OTHER = 'other';

    protected $fillable = [
        'claim_id',
        'uploaded_by',
        'type',
        'original_name',
        'path',
        'mime_type',
        'size',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_INVOICE => 'Invoice',
            self::TYPE_PROOF_OF_PAYMENT => 'Proof of payment',
            self::TYPE_PHOTO => 'Event photograph',
            self::TYPE_SCREENSHOT => 'Digital advertising screenshot',
            self::TYPE_OTHER => 'Supporting document',
        ];
    }

    public function typeLabel(): string
    {
        return self::typeLabels()[$this->type] ?? ucfirst(str_replace('_', ' ', $this->type));
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function humanSize(): string
    {
        $size = $this->size;

        if ($size >= 1_048_576) {
            return number_format($size / 1_048_576, 1).' MB';
        }

        return max(1, (int) round($size / 1024)).' KB';
    }
}
