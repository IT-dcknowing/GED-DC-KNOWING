<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delegation extends Model
{
    use BelongsToCompany;

    use HasFactory;

    protected $fillable = [
        'company_id',
        'user_id',           // Collaborateur délégant
        'delegate_id',       // Stagiaire délégataire
        'operation',         // Ex: "classify_document_on_doc_5"
        'document_id',       // Document concerné (si applicable)
        'expires_at',        // Date d'expiration
        'status',            // pending, accepted, executed, cancelled
    ];

    /**
     * Get the user who delegated (délégant).
     */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the delegatee (stagiaire).
     */
    public function delegatee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /**
     * Vérifier si la délégation est active (non expirée et en attente/acceptée).
     */
    public function isActive(): bool
    {
        return $this->status === 'pending' || $this->status === 'accepted'
            && (! $this->expires_at || $this->expires_at >= now());
    }

    /**
     * Vérifier si la délégation a été exécutée.
     */
    public function isExecuted(): bool
    {
        return $this->status === 'executed';
    }

    /**
     * Vérifier si la délégation a été annulée.
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}