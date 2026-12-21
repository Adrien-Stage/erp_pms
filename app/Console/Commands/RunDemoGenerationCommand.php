<?php

namespace App\Console\Commands;

use App\Jobs\DemoGenerationJob;
use App\Services\DemoDataService;
use App\Services\TenantDatabase;
use Illuminate\Console\Command;

/**
 * Exécute un DemoGenerationRun en ligne de commande (fallback lorsque aucun worker
 * supervisord n'est démarré dans l'environnement local).
 */
class RunDemoGenerationCommand extends Command
{
    protected $signature = 'demo:run-job {runId : Identifiant DemoGenerationRun}';

    protected $description = 'Exécute une tâche d’installation ou de purge de données de démonstration';

    public function handle(DemoDataService $demo, TenantDatabase $tenantDb): int
    {
        (new DemoGenerationJob((int) $this->argument('runId')))->handle($demo, $tenantDb);

        return self::SUCCESS;
    }
}
