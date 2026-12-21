<?php

namespace App\Services;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Demo\Config\DemoConfiguration;
use Demo\Purger;
use Demo\Registre;
use Demo\Seeders\AbstractModuleSeeder;
use Demo\Seeders\BookingSeeder;
use Demo\Seeders\StaffSeeder;
use Demo\Support\DemoContext;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Installation et désinstallation du jeu de démonstration dans un établissement.
 *
 * Orchestre les générateurs modulaires (/demo/Seeders) selon la capacité
 * configurée, la période [start_date .. today], la graine de reproductibilité
 * et les modules réellement activés sur l'établissement.
 *
 * Après écriture transactionnelle en base, appelle la passerelle sécurisée de
 * wetchah_app (/api/demo/finalize) pour facturer les séjours, comptabiliser
 * le grand livre SYSCOHADA, exécuter les clôtures journalières, déposer les
 * médias et synchroniser le site web public.
 */
class DemoDataService
{
    public function __construct(
        private TenantDatabase $tenantDb,
        private ?EtablissementApi $api = null,
        private ?DemoWebsiteSyncService $websiteSync = null,
    ) {}

    /** Racine du dossier /demo. */
    private function racine(): string
    {
        return base_path('demo');
    }

    /**
     * Installe ou complète le jeu de démonstration selon les paramètres fournis.
     *
     * @param  callable  $log  fn(string $etape, string $message, string $niveau, ?int $progress = null)
     * @param  array<string, mixed>|null  $config
     * @return array{total:int, etapes:array<int, array{label:string, count:int, skipped:bool}>}
     */
    public function install(Tenant $tenant, callable $log, ?array $config = null): array
    {
        $manifeste = $this->manifeste();
        $donnees = $this->donnees();
        $modules = $this->modulesActifs($tenant);

        $rawConfig = $config ?? DemoConfiguration::forTenant($tenant);
        $validConfig = DemoConfiguration::validate($rawConfig, $modules);
        $context = new DemoContext($validConfig, $modules, $tenant);

        $this->notifier($log, 'start', "Installation du jeu démo pour « {$tenant->name} » (graine {$validConfig['seed']})…", 'info', 2);

        $pdo = $this->tenantDb->connect($tenant);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->verifierBase($pdo);

        $etapes = [];
        $total = 0;
        $steps = $manifeste['steps'] ?? [];
        $stepCount = max(1, count($steps));

        $pdo->beginTransaction();

        try {
            Registre::preparer($pdo, $donnees);

            foreach ($steps as $idx => $etape) {
                $classe = 'Demo\\Seeders\\'.$etape['seeder'];

                if (! class_exists($classe)) {
                    throw new RuntimeException("Seeder introuvable : {$etape['seeder']}.");
                }

                /** @var AbstractModuleSeeder $seeder */
                $seeder = new $classe($pdo, $donnees, $manifeste['volume'] ?? [], $context);
                $module = $seeder->module();
                $pct = 5 + (int) round((($idx + 1) / $stepCount) * 70);

                if ($module !== null && ! in_array($module, $modules, true)) {
                    $this->notifier($log, 'skip', "· {$seeder->label()} — module « {$module} » inactif, ignoré.", 'info', $pct);
                    $etapes[] = ['label' => $seeder->label(), 'count' => 0, 'skipped' => true];

                    continue;
                }

                $nb = $seeder->seed();
                $total += $nb;

                $this->notifier(
                    $log,
                    'step',
                    $nb > 0
                        ? "✅ {$seeder->label()} : {$nb} enregistrement(s)."
                        : "· {$seeder->label()} : déjà en place, rien à ajouter.",
                    $nb > 0 ? 'success' : 'info',
                    $pct
                );

                $etapes[] = ['label' => $seeder->label(), 'count' => $nb, 'skipped' => false];
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->notifier($log, 'error', "Échec : {$e->getMessage()} — aucune donnée conservée.", 'error', null);

            throw $e;
        }

        // Phase post-commit : passerelle métier wetchah_app (facturation, grand livre SYSCOHADA, night audits, médias)
        $api = $this->api ?? (function_exists('app') ? app(EtablissementApi::class) : null);
        $websiteSync = $this->websiteSync ?? app(DemoWebsiteSyncService::class);

        if ($api !== null && $api->disponible($tenant)) {
            $uploadedAssets = $websiteSync->uploadAssetsToTenantApp($tenant, $api);
            if ($uploadedAssets > 0) {
                $this->notifier($log, 'assets', "📷 Médias locaux déployés vers l'application ({$uploadedAssets} image(s)).", 'info', 80);
            }

            $hasLedger = in_array('ledger', $modules, true);
            $hasAnalytics = in_array('analytics', $modules, true);

            try {
                $totalInvoices = 0;
                $totalEntries = 0;
                $totalAudits = 0;
                $bridgeError = null;

                // 1) Facturation par lots de 250 séjours pour éviter tout timeout HTTP PHP-FPM / Nginx.
                for ($batch = 0; $batch < 50; $batch++) {
                    $resp = $api->requete($tenant, 'POST', '/api/demo/finalize', [
                        'phase' => 'invoices',
                        'invoice_limit' => 250,
                        'start_date' => $context->timeline->start->toDateString(),
                        'end_date' => $context->timeline->today->toDateString(),
                        'backfill_invoices' => true,
                        'post_ledger' => false,
                        'close_night_audits' => false,
                        'evaluate_alerts' => false,
                        'seed_bank_and_assets' => false,
                    ], 55);

                    if (! $resp?->successful()) {
                        $bridgeError = $resp ? "HTTP {$resp->status()}" : 'réponse vide';
                        break;
                    }

                    $createdMap = $resp->json('created', []);
                    if (is_array($createdMap)) {
                        $total += $this->enregistrerPasserelleDansRegistre($pdo, $createdMap);
                    }
                    $stats = $resp->json('stats', []);
                    $totalInvoices += (int) ($stats['invoices'] ?? 0);
                    if ((int) ($stats['remaining_invoices'] ?? 0) <= 0) {
                        break;
                    }
                }

                // 2) Grand livre & clôtures journalières mois par mois (< 15 s par tranche).
                if ($bridgeError === null && $hasLedger) {
                    $slices = $this->decouperEnTranchesMensuelles($context->timeline->start, $context->timeline->today);
                    $sliceCount = max(1, count($slices));
                    foreach ($slices as $sIdx => [$sliceStart, $sliceEnd]) {
                        $resp = $api->requete($tenant, 'POST', '/api/demo/finalize', [
                            'phase' => 'ledger',
                            'start_date' => $sliceStart->toDateString(),
                            'end_date' => $sliceEnd->toDateString(),
                            'backfill_invoices' => false,
                            'post_ledger' => true,
                            'close_night_audits' => true,
                            'evaluate_alerts' => false,
                            'seed_bank_and_assets' => false,
                        ], 55);

                        if (! $resp?->successful()) {
                            $bridgeError = $resp ? "HTTP {$resp->status()} (tranche {$sliceStart->format('Y-m')})" : 'réponse vide';
                            break;
                        }

                        $createdMap = $resp->json('created', []);
                        if (is_array($createdMap)) {
                            $total += $this->enregistrerPasserelleDansRegistre($pdo, $createdMap);
                        }
                        $stats = $resp->json('stats', []);
                        $totalEntries += (int) ($stats['journal_entries'] ?? 0);
                        $totalAudits += (int) ($stats['night_audits'] ?? 0);
                        $pctBridge = 82 + (int) round((($sIdx + 1) / $sliceCount) * 10);
                        $this->notifier($log, 'ledger_chunk', "📒 Comptabilisation {$sliceStart->format('m/Y')}…", 'info', $pctBridge);
                    }

                    // 3) Immobilisations, rapprochement bancaire & alertes de gestion.
                    if ($bridgeError === null) {
                        $resp = $api->requete($tenant, 'POST', '/api/demo/finalize', [
                            'phase' => 'extras',
                            'start_date' => $context->timeline->start->toDateString(),
                            'end_date' => $context->timeline->today->toDateString(),
                            'backfill_invoices' => false,
                            'post_ledger' => $hasLedger,
                            'close_night_audits' => false,
                            'evaluate_alerts' => $hasAnalytics,
                            'seed_bank_and_assets' => true,
                        ], 55);

                        if ($resp?->successful()) {
                            $createdMap = $resp->json('created', []);
                            if (is_array($createdMap)) {
                                $total += $this->enregistrerPasserelleDansRegistre($pdo, $createdMap);
                            }
                            $stats = $resp->json('stats', []);
                            $totalEntries += (int) ($stats['journal_entries'] ?? 0);
                        }
                    }
                }

                if ($bridgeError !== null) {
                    $this->notifier($log, 'warn', "⚠️ Passerelle comptable interrompue ({$bridgeError}).", 'info', 92);
                } else {
                    $this->notifier(
                        $log,
                        'ledger',
                        sprintf(
                            '📒 Facturation & Comptabilité SYSCOHADA : %d facture(s), %d écriture(s), %d clôture(s) journalière(s).',
                            $totalInvoices,
                            $totalEntries,
                            $totalAudits
                        ),
                        'success',
                        92
                    );
                }
            } catch (Throwable $e) {
                $this->notifier($log, 'warn', "⚠️ Passerelle comptable non exécutée ({$e->getMessage()}).", 'info', 92);
            }
        }

        // Synchronisation éditoriale wetchah_site (uniquement si le module website est actif)
        if (in_array('website', $modules, true)) {
            $websiteSync->syncSiteContent($tenant, $validConfig, $modules, $donnees['hotel'] ?? []);
            $this->notifier($log, 'website', '🌐 Site vitrine alimenté depuis les données de l’établissement.', 'success', 97);
        }

        $this->notifier($log, 'done', "Terminé : {$total} enregistrement(s) au total.", 'success', 100);

        return ['total' => $total, 'etapes' => $etapes];
    }

    /**
     * Retire le jeu de démonstration sans toucher aux données réelles.
     *
     * @param  callable  $log  fn(string $etape, string $message, string $niveau, ?int $progress = null)
     * @return array{total:int, kept:array<int, string>}
     */
    public function purge(Tenant $tenant, callable $log): array
    {
        $this->notifier($log, 'start', "Retrait des données de démonstration de « {$tenant->name} »…", 'info', 5);

        $pdo = $this->tenantDb->connect($tenant);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->verifierBase($pdo);

        // Si l'app est joignable, lui confie d'abord la purge sécurisée du grand livre et des médias.
        $api = $this->api ?? (function_exists('app') ? app(EtablissementApi::class) : null);
        if ($api !== null && $api->disponible($tenant) && Registre::existe($pdo)) {
            $idsOf = function (string $table) use ($pdo): array {
                $stmt = $pdo->prepare('SELECT record_id FROM '.Registre::TABLE.' WHERE table_name = ?');
                $stmt->execute([$table]);

                return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            };

            try {
                $api->requete($tenant, 'POST', '/api/demo/purge', [
                    'journal_entry_ids' => $idsOf('journal_entries'),
                    'night_audit_ids' => $idsOf('night_audits'),
                    'fixed_asset_ids' => $idsOf('fixed_assets'),
                    'bank_statement_ids' => $idsOf('bank_statements'),
                    'management_alert_ids' => $idsOf('management_alerts'),
                    'clean_demo_assets' => true,
                ], 60);
            } catch (Throwable) {
                // La purge locale SQL prend le relais en cas d'indisponibilité HTTP.
            }
        }

        $pdo->beginTransaction();

        try {
            $resultat = (new Purger($pdo, $this->donnees()))->purge($log);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $this->notifier($log, 'error', "Échec : {$e->getMessage()} — rien n'a été supprimé.", 'error', null);

            throw $e;
        }

        $websiteSync = $this->websiteSync ?? app(DemoWebsiteSyncService::class);
        $websiteSync->clearDemoSiteContent($tenant);

        foreach ($resultat['kept'] as $note) {
            $this->notifier($log, 'kept', "· {$note}", 'info', null);
        }

        $this->notifier($log, 'done', "Terminé : {$resultat['total']} enregistrement(s) supprimé(s).", 'success', 100);

        return $resultat;
    }

    /** Mot de passe commun aux comptes du personnel de démonstration (staff.json). */
    public function motDePasse(): string
    {
        return (string) ($this->lireJson($this->racine().'/data/staff.json')['password'] ?? '');
    }

    /**
     * Les comptes du personnel de démonstration présents dans l'établissement.
     *
     * @return list<array{name:string, email:string, team:string, title:?string, role:?string, role_name:?string, acces:?string, department:?string, actif:bool}>
     */
    public function comptes(Tenant $tenant): array
    {
        $jeu = $this->lireJson($this->racine().'/data/staff.json');

        try {
            $pdo = $this->tenantDb->connect($tenant);
            $stmt = $pdo->prepare(
                'SELECT u.email, u.is_active, d.name AS department, r.slug, r.name AS role_name, r.description
                 FROM users u
                 LEFT JOIN departments d ON d.id = u.department_id
                 LEFT JOIN role_user ru ON ru.user_id = u.id
                 LEFT JOIN roles r ON r.id = ru.role_id
                 WHERE lower(u.email) LIKE ?'
            );
            $stmt->execute(['%@'.StaffSeeder::DOMAINE]);
            $presents = [];

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
                $presents[strtolower($ligne['email'])] ??= $ligne;
            }
        } catch (Throwable) {
            return [];
        }

        $comptes = [];

        foreach ($jeu['staff'] as $personne) {
            $present = $presents[strtolower($personne['email'])] ?? null;

            if ($present === null) {
                continue;
            }

            $comptes[] = [
                'name' => $personne['name'],
                'email' => $personne['email'],
                'team' => $personne['team'],
                'title' => $personne['title'] ?? null,
                'role' => $present['slug'],
                'role_name' => $present['role_name'],
                'acces' => $present['description'],
                'department' => $present['department'],
                'actif' => (bool) $present['is_active'],
            ];
        }

        return $comptes;
    }

    /** L'établissement porte-t-il déjà des données de démonstration ? */
    public function estInstalle(Tenant $tenant): bool
    {
        try {
            $pdo = $this->tenantDb->connect($tenant);

            if (Registre::nonVide($pdo)) {
                return true;
            }

            $stmt = $pdo->prepare('SELECT 1 FROM bookings WHERE booking_number LIKE ? LIMIT 1');
            $stmt->execute([BookingSeeder::PREFIXE.'%']);

            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Découpe une plage de dates en tranches mensuelles [début, fin].
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function decouperEnTranchesMensuelles(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $slices = [];
        $cursor = $start->startOfDay();
        $limit = $end->startOfDay();

        while ($cursor->lessThanOrEqualTo($limit)) {
            $monthEnd = $cursor->endOfMonth()->startOfDay();
            if ($monthEnd->greaterThan($limit)) {
                $monthEnd = $limit;
            }
            $slices[] = [$cursor, $monthEnd];
            $cursor = $monthEnd->addDay();
        }

        return $slices;
    }

    /** Enregistre dans demo_records chaque ID créé par wetchah_app via /api/demo/finalize. */
    private function enregistrerPasserelleDansRegistre(PDO $pdo, array $createdMap): int
    {
        if (! Registre::existe($pdo)) {
            return 0;
        }

        $total = 0;
        foreach ($createdMap as $table => $ids) {
            if (! is_array($ids)) {
                continue;
            }
            foreach ($ids as $id) {
                Registre::noter($pdo, (string) $table, (int) $id);
                $total++;
            }
        }

        return $total;
    }

    private function notifier(callable $log, string $etape, string $message, string $niveau, ?int $progress): void
    {
        $log($etape, $message, $niveau, $progress);
    }

    private function verifierBase(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name IN ('customers', 'rooms', 'bookings')"
            );
        } else {
            $stmt = $pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = 'public' AND table_name IN ('customers', 'rooms', 'bookings')"
            );
        }

        if ((int) $stmt->fetchColumn() < 3) {
            throw new RuntimeException(
                "La base de cet établissement n'est pas encore migrée. "
                ."Terminez le provisioning avant d'installer les données de démonstration."
            );
        }
    }

    /** @return list<string> */
    private function modulesActifs(Tenant $tenant): array
    {
        return DemoConfiguration::activeModules($tenant);
    }

    /** @return array<string, mixed> */
    private function manifeste(): array
    {
        return $this->lireJson($this->racine().'/manifest.json');
    }

    /** @return array<string, array> */
    private function donnees(): array
    {
        $donnees = [];

        foreach (glob($this->racine().'/data/*.json') ?: [] as $fichier) {
            $donnees[basename($fichier, '.json')] = $this->lireJson($fichier);
        }

        return $donnees;
    }

    private function lireJson(string $chemin): array
    {
        if (! is_file($chemin)) {
            throw new RuntimeException("Fichier de démonstration manquant : {$chemin}");
        }

        $contenu = json_decode((string) file_get_contents($chemin), true);

        if (! is_array($contenu)) {
            throw new RuntimeException("JSON invalide dans : {$chemin}");
        }

        return $contenu;
    }
}
