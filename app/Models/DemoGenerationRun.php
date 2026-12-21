<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Suivi d'exécution d'une installation ou d'une purge de données de démonstration.
 */
class DemoGenerationRun extends Model
{
    public const ACTION_INSTALL = 'install';

    public const ACTION_PURGE = 'purge';

    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'tenant_id',
        'action',
        'status',
        'progress',
        'current_step',
        'config',
        'logs',
        'result',
        'error_message',
        'initiated_by',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'progress' => 'integer',
        'config' => 'array',
        'logs' => 'array',
        'result' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
