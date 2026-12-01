<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Décision du circuit de validation (historique de la fenêtre « Examen du document »).
 * Une décision n'est jamais modifiée.
 */
#[Fillable(['company_id', 'document_id', 'user_id', 'action', 'reason', 'version_number', 'created_at'])]
class DocumentDecision extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public const SUBMITTED = 'soumission';

    public const TAKEN = 'prise_en_charge';

    public const APPROVED = 'validation';

    public const REJECTED = 'rejet';

    public const LABELS = [
        self::SUBMITTED => 'Soumission',
        self::TAKEN => 'Prise en charge',
        self::APPROVED => 'Validation',
        self::REJECTED => 'Rejet',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['version_number' => 'integer', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
