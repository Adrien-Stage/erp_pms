<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Journal interne propriétaire : suivi des constats, interpellations de
 * directeurs et propositions d'ajustement par établissement.
 */
class OwnerInterpellation extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const CATEGORIES = [
        'caisse' => 'Caisse & écarts',
        'recette' => 'Recettes & gratuités',
        'depense' => 'Dépenses & achats',
        'creance' => 'Créances clients',
        'dette' => 'Dettes fournisseurs',
        'occupation' => 'Occupation & tarifs',
        'stock' => 'Stocks',
        'audit' => 'Audit & contrôles',
        'general' => 'Général',
    ];

    protected $fillable = [
        'owner_id',
        'tenant_id',
        'title',
        'director_name',
        'category',
        'metric_label',
        'captured_amount',
        'period_label',
        'note',
        'adjustment_proposal',
        'status',
        'resolution_note',
        'closed_at',
    ];

    protected $casts = [
        'captured_amount' => 'integer',
        'closed_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
