<?php

namespace App\Jobs;

use App\Models\AuditLog;
use App\Models\DemoGenerationRun;
use App\Services\DemoDataService;
use App\Services\TenantDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Exécution asynchrone (ou synchrone en test) de l'installation du jeu de démonstration
 * avec remontée en direct de la progression et des journaux vers DemoGenerationRun.
 */
class DemoGenerationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly int $runId) {}

    public function handle(DemoDataService $demo, TenantDatabase $tenantDb): void
    {
        $run = DemoGenerationRun::with('tenant')->find($this->runId);
        if (! $run || ! $run->tenant) {
            return;
        }

        // Évite toute double exécution si lancé en fallback alors que le worker l'a déjà pris.
        if ($run->status === DemoGenerationRun::STATUS_COMPLETED || $run->status === DemoGenerationRun::STATUS_RUNNING) {
            return;
        }

        $tenant = $run->tenant;
        $logs = is_array($run->logs) ? $run->logs : [];

        $run->update([
            'status' => DemoGenerationRun::STATUS_RUNNING,
            'progress' => 2,
            'current_step' => 'Connexion à la base de l’établissement…',
            'started_at' => now(),
        ]);

        $logger = function (string $etape, string $message, string $niveau = 'info', ?int $pct = null) use ($run, &$logs): void {
            $logs[] = [
                'step' => $etape,
                'message' => $message,
                'level' => $niveau,
                'at' => now()->format('H:i:s'),
            ];

            $payload = [
                'logs' => array_slice($logs, -80),
                'current_step' => $message,
            ];
            if ($pct !== null) {
                $payload['progress'] = max(0, min(99, $pct));
            }

            $run->update($payload);
        };

        try {
            $resultat = $run->action === DemoGenerationRun::ACTION_PURGE
                ? $demo->purge($tenant, $logger)
                : $demo->install($tenant, $logger, $run->config ?? null);

            $tenantDb->syncUsersCount($tenant);

            AuditLog::record(
                $run->initiated_by,
                $run->action === DemoGenerationRun::ACTION_PURGE ? 'purge_demo_data' : 'seed_demo_data',
                $run->action === DemoGenerationRun::ACTION_PURGE
                    ? "Données de démonstration retirées de {$tenant->name} ({$resultat['total']} enregistrements)"
                    : "Données de démonstration installées pour {$tenant->name} ({$resultat['total']} enregistrements)",
                'tech_admin',
                ['run_id' => $run->id, 'config' => $run->config]
            );

            $run->update([
                'status' => DemoGenerationRun::STATUS_COMPLETED,
                'progress' => 100,
                'current_step' => 'Terminé',
                'result' => $resultat,
                'logs' => array_slice($logs, -100),
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            AuditLog::record(
                $run->initiated_by,
                $run->action === DemoGenerationRun::ACTION_PURGE ? 'purge_demo_error' : 'seed_demo_error',
                "Échec opération démonstration pour {$tenant->name} : ".$e->getMessage(),
                'tech_admin',
                ['run_id' => $run->id]
            );

            $logs[] = [
                'step' => 'error',
                'message' => $e->getMessage(),
                'level' => 'error',
                'at' => now()->format('H:i:s'),
            ];

            $run->update([
                'status' => DemoGenerationRun::STATUS_FAILED,
                'current_step' => 'Échec',
                'error_message' => $e->getMessage(),
                'logs' => array_slice($logs, -100),
                'finished_at' => now(),
            ]);

            throw $e;
        }
    }
}
