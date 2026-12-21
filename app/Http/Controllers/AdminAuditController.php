<?php

namespace App\Http\Controllers;

use App\Jobs\DemoGenerationJob;
use App\Models\AssistanceSession;
use App\Models\AuditLog;
use App\Models\BackupSchedule;
use App\Models\DemoGenerationRun;
use App\Models\Tenant;
use App\Models\TenantBackup;
use App\Models\User;
use App\Services\BusinessReportExporter;
use App\Services\BusinessReportingClient;
use App\Services\DemoDataService;
use App\Services\TenantBackupService;
use App\Services\PermissionMatrixClient;
use App\Services\TenantDatabase;
use App\Services\TenantProvisioningService;
use App\Support\SiteContentSchema;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Demo\Config\DemoConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AdminAuditController extends Controller
{
    /**
     * Dashboard TECH (Supervision globale)
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403, 'Accès interdit - Rôle TECH_ADMIN requis.');
        }

        $activeTab = $request->input('tab', 'dashboard');
        $subTab = $request->input('sub', 'logs');

        // Logs d'audit (SQLite)
        $logsQuery = AuditLog::with(['user'])->latest();

        if ($request->filled('user_id')) {
            $logsQuery->where('user_id', $request->user_id);
        }
        if ($request->filled('event_type')) {
            $logsQuery->where('event_type', $request->event_type);
        }
        if ($request->filled('module')) {
            $logsQuery->where('module', $request->module);
        }

        $logs = $logsQuery->paginate(20, ['*'], 'logs_page')->withQueryString();

        // Utilisateurs (SQLite)
        $usersQuery = User::query();
        if ($request->filled('user_search')) {
            $search = trim((string) $request->user_search);
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('role', 'like', "%{$search}%");
            });
        }
        $users = $usersQuery->orderBy('name')->paginate(10, ['*'], 'users_page')->withQueryString();

        // Établissements (SQLite)
        $tenants = Tenant::orderBy('name')->get();
        if (in_array($activeTab, ['tenants', 'establishments', 'dashboard'], true)) {
            app(TenantDatabase::class)->syncUsersCountForTenants($tenants);
        }
        $allUsers = User::orderBy('name')->get();

        // Statistiques d'administration
        $auditStats = [
            'total_logs' => AuditLog::count(),
            'total_users' => User::count(),
            'active_users' => User::where('is_active', true)->count(),
            'inactive_users' => User::where('is_active', false)->count(),
            'total_tenants' => Tenant::count(),
            'active_tenants' => Tenant::where('is_active', true)->count(),
        ];

        return view('admin.dashboard', compact(
            'activeTab',
            'subTab',
            'logs',
            'users',
            'tenants',
            'allUsers',
            'auditStats'
        ));
    }

    public function indexTenants()
    {
        return redirect()->route('tech.dashboard', ['tab' => 'tenants']);
    }

    public function createTenant()
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }
        $owners = User::where('role', User::ROLE_OWNER)->orderBy('name')->get();

        return view('admin.tenants.create', compact('owners'));
    }

    public function storeTenant(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        // 1. Initial Validation
        $rules = [
            'owner_type' => ['required', 'in:new,existing'],

            // If new owner
            'owner_name' => ['required_if:owner_type,new', 'nullable', 'string', 'max:255'],
            'owner_email' => ['required_if:owner_type,new', 'nullable', 'email', 'max:255', 'unique:users,email'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'owner_company' => ['nullable', 'string', 'max:255'],
            'owner_nationality' => ['required_if:owner_type,new', 'nullable', 'string', 'max:100'],
            'owner_password' => ['required_if:owner_type,new', 'nullable', 'string', 'min:8'],

            // If existing owner
            'owner_id' => ['required_if:owner_type,existing', 'nullable', 'exists:users,id'],

            // Step 2: Technical Configuration
            'db_name' => ['required', 'string', 'max:255', 'unique:tenants,db_name'],
            'app_port' => ['required', 'integer', 'unique:tenants,app_port'],
            'db_username' => ['nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'db_port' => ['nullable', 'string', 'max:10'],
            'docker_app_container' => ['nullable', 'string', 'max:255'],
            'docker_db_container' => ['nullable', 'string', 'max:255'],
            'compose_base_path' => ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) {
                if ($value === null || $value === '') {
                    return;
                }
                try {
                    $reel = app(\App\Services\DirectoryBrowser::class)->normaliser($value);
                } catch (\InvalidArgumentException $e) {
                    return $fail($e->getMessage());
                }
                if (!is_writable($reel)) {
                    $fail("La console ne peut pas écrire dans {$reel} : donnez-lui ce dossier (sudo chown 33:33 {$reel}) ou choisissez-en un autre.");
                }
            }],

            // Source du template applicatif (toujours GitHub)

            // Step 3: Establishment Info
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:tenants,slug'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'currency' => ['required', 'string', 'max:3'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'max:2048'],

            // Theme Colors
            'theme' => ['nullable', 'array'],
            'theme.primary' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.secondary' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.accent' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.dark' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.surface_dark' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.text_on_light' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme.text_on_dark' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],

            // Modules
            'modules' => ['nullable', 'array'],
        ];

        $request->validate($rules);

        // 2. Resolve Owner ID
        $ownerId = null;
        if ($request->owner_type === 'new') {
            $newOwner = User::create([
                'name' => $request->owner_name,
                'email' => $request->owner_email,
                'phone' => $request->owner_phone,
                'company_name' => $request->owner_company,
                'nationality' => $request->owner_nationality,
                'password' => Hash::make($request->owner_password),
                'role' => User::ROLE_OWNER,
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $ownerId = $newOwner->id;
        } else {
            $ownerId = $request->owner_id;
        }

        // 3. Process Logo Upload
        $logoPath = null;
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('logos', 'public');
        }

        // 4. Form Settings JSON and Modules
        $settings = [
            'country' => $request->country ?? 'Cameroun',
            'city' => $request->city ?? 'Douala',
            'logo' => $logoPath,
            // Intention mémorisée, pas encore exécutée : la base de
            // l'établissement n'existe pas à cet instant. Le flux de
            // provisioning l'installera une fois les migrations passées.
            'seed_demo_data' => $request->boolean('seed_demo_data'),
            'theme' => $request->theme ?? [
                'primary' => '#391F0E',
                'secondary' => '#CCAB87',
                'accent' => '#EED4A3',
                'dark' => '#0F0201',
                'surface_dark' => '#2C1810',
                'text_on_light' => '#391F0E',
                'text_on_dark' => '#CCAB87',
            ],
        ];

        $modules = [];
        if ($request->has('modules') && is_array($request->modules)) {
            $modules = array_keys($request->modules);
        }
        $modules = $this->applyModuleDependencies($modules);

        // 5. Créer le Tenant en base (statut 'creating' — le provisioning Docker suit via SSE)
        $tenant = Tenant::create([
            'name' => $request->name,
            'slug' => $request->slug,
            'address' => $request->address,
            'phone' => $request->phone,
            'email' => $request->email,
            'currency' => $request->currency,
            'owner_id' => $ownerId,
            'db_name' => $request->db_name,
            'db_username' => $request->db_username ?? 'pms',
            'db_password' => $request->db_password ?? 'secret',
            'app_port' => $request->app_port,
            'compose_base_path' => $request->filled('compose_base_path') ? (rtrim(realpath($request->compose_base_path) ?: $request->compose_base_path, '/') ?: '/') : null,
            'db_port' => $request->db_port ?? 5434,
            'docker_app_container' => 'meka-erp-'.$request->slug.'-app',
            'docker_db_container' => 'meka-erp-'.$request->slug.'-db',
            'docker_status' => 'creating',
            'is_active' => true,
            'settings' => $settings,
            'modules' => $modules,
            'api_enabled' => in_array('api', $modules, true),
            'website_enabled' => in_array('website', $modules, true),
            'grc_enabled' => in_array('grc', $modules, true),
        ]);

        AuditLog::record(
            Auth::id(),
            'create_tenant',
            "Création de l'établissement {$tenant->name} (slug: {$tenant->slug})",
            'tech_admin'
        );

        // Rediriger vers la page de l'établissement — le provisioning démarre via SSE
        return redirect()
            ->route('tech.establishments.show', $tenant)
            ->with('start_provisioning', true)
            ->with('success', "Établissement « {$tenant->name} » créé. Le provisioning Docker va démarrer.");
    }

    public function showTenant(Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $section = request('section', 'overview');
        $tenantUsers = collect();
        $tenantDepartments = collect();

        try {
            $tenantDb = app(TenantDatabase::class);

            if ($section === 'users' || $section === 'departments') {
                $tenantUsers = collect($tenantDb->users($tenant));

                // users_count est un compteur dénormalisé
                if ($tenant->users_count !== $tenantUsers->count()) {
                    $tenant->update(['users_count' => $tenantUsers->count()]);
                    $tenant->users_count = $tenantUsers->count();
                }
            } else {
                $tenantDb->syncUsersCount($tenant);
            }

            if ($section === 'users' || $section === 'modules' || $section === 'departments') {
                $tenantDepartments = collect($tenantDb->departments($tenant));
            }
        } catch (\Exception $e) {
            Log::warning("Could not fetch tenant users/departments for {$tenant->name}: ".$e->getMessage());
            if ($section === 'users' || $section === 'departments') {
                session()->now('error', "Impossible de se connecter à la base de données de l'établissement : ".$e->getMessage());
            }
        }

        // Uniquement pour l'onglet qui l'affiche : la sonde ouvre une connexion
        // à la base de l'établissement, inutile sur les autres écrans.
        $demoDataInstalled = $section === 'settings'
            && app(DemoDataService::class)->estInstalle($tenant);

        // Le personnel de démonstration et ses accès, sur le même onglet.
        $demoComptes = $section === 'settings'
            ? app(DemoDataService::class)->comptes($tenant)
            : [];
        $demoMotDePasse = $demoComptes !== [] ? app(DemoDataService::class)->motDePasse() : null;

        $demoActiveModules = DemoConfiguration::activeModules($tenant);
        $demoConfig = DemoConfiguration::forTenant($tenant);
        $demoProfiles = DemoConfiguration::profiles();
        $demoEstimate = DemoConfiguration::estimateVolume($demoConfig, $demoActiveModules);
        $demoActiveRun = Schema::hasTable('demo_generation_runs')
            ? DemoGenerationRun::where('tenant_id', $tenant->id)
                ->whereIn('status', [DemoGenerationRun::STATUS_PENDING, DemoGenerationRun::STATUS_RUNNING])
                ->latest('id')
                ->first()
            : null;

        return view('admin.tenants.show', compact(
            'tenant', 'tenantUsers', 'tenantDepartments', 'section',
            'demoDataInstalled', 'demoComptes', 'demoMotDePasse',
            'demoConfig', 'demoProfiles', 'demoEstimate', 'demoActiveModules', 'demoActiveRun'
        ));
    }

    /**
     * Connexion PDO à la base applicative propre à un établissement.
     *
     * Se connecte via le nom du container DB du tenant sur le réseau Docker
     * partagé 'pms' (ex: meka-erp-{slug}-db) — PAS via l'alias générique
     * "db", qui résout vers la base de l'admin lui-même (son propre service
     * "db"), pas celle du tenant. Repli sur le port hôte mappé (127.0.0.1)
     * si l'admin ne tourne pas sur le réseau Docker (dev local hors conteneur).
     */
    private function connectToTenantDatabase(Tenant $tenant): \PDO
    {
        $safeDbName = preg_replace('/[^a-zA-Z0-9_]/', '', $tenant->db_name);
        $dbUser = $tenant->db_username ?? 'pms';
        $dbPass = $tenant->db_password ?? 'secret';
        $dbContainer = $tenant->docker_db_container ?: ('meka-erp-'.$tenant->slug.'-db');

        $options = [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_TIMEOUT => 3,
        ];

        // Connexion PDO directe, hors connecteur Laravel : le fuseau de
        // config/database.php ne s'y applique pas, on le pose à la main pour
        // que NOW() et CURRENT_DATE répondent dans le fuseau de la plateforme.
        $fuseau = str_replace("'", "''", (string) config('app.timezone'));

        try {
            $pdo = new \PDO("pgsql:host={$dbContainer};port=5432;dbname={$safeDbName}", $dbUser, $dbPass, $options);
        } catch (\PDOException $e) {
            $pdo = new \PDO("pgsql:host=127.0.0.1;port={$tenant->db_port};dbname={$safeDbName}", $dbUser, $dbPass, $options);
        }

        $pdo->exec("SET TIME ZONE '{$fuseau}'");

        return $pdo;
    }

    public function updateTenant(Request $request, Tenant $tenant, \App\Services\TenantDirectoryClient $annuaire)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'country' => ['nullable', 'string', 'max:100'],
            'currency' => ['nullable', 'string', 'size:3'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,gif,webp', 'max:2048'],
            'theme' => ['nullable', 'array'],
            'theme.*' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'theme.*.regex' => 'Chaque couleur doit être une valeur hexadécimale de la forme #RRGGBB.',
        ]);

        // Le slug est posté par le formulaire mais volontairement ignoré : il
        // nomme le conteneur applicatif et la base de l'établissement, et le
        // renommer ici les laisserait orphelins sans rien redéployer.
        $tenant->fill(collect($validated)->only(['name', 'address', 'phone', 'email'])->all());

        if ($request->filled('currency')) {
            $tenant->currency = strtoupper($request->string('currency')->toString());
        }

        // Pays, thème et logo vivent dans settings : on fusionne pour ne pas
        // effacer les clés que ce formulaire ne porte pas.
        $settings = $tenant->settings ?? [];

        if ($request->has('country')) {
            $settings['country'] = $validated['country'] ?? null;
        }

        if ($request->filled('theme')) {
            $settings['theme'] = array_merge(
                $settings['theme'] ?? [],
                array_filter($validated['theme'] ?? [], fn ($v) => $v !== null && $v !== '')
            );
        }

        if ($request->hasFile('logo')) {
            // L'ancien fichier part avec le nouveau : sans cela, chaque
            // remplacement laisse un orphelin sur le disque.
            if (! empty($settings['logo'])) {
                Storage::disk('public')->delete($settings['logo']);
            }
            $settings['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $tenant->settings = $settings;
        $tenant->save();

        AuditLog::record(
            $user->id,
            'update_tenant',
            "Modification des informations générales de l'établissement {$tenant->name}",
            'tech_admin',
            ['tenant_id' => $tenant->id, 'champs' => array_keys($request->except(['_token', '_method', 'slug']))]
        );

        // L'application affiche ces informations (en-têtes, factures,
        // éditions, couleurs) sans pouvoir les modifier : elle les reçoit
        // d'ici. Le logo reste celui que la direction importe chez elle.
        if ($tenant->provisioned_at === null) {
            return back()->with('success', "Établissement mis à jour. L'application les recevra au prochain enregistrement, une fois provisionnée.");
        }

        $envoi = $annuaire->modifierEtablissement($tenant, [
            'name'     => $tenant->name,
            'address'  => $tenant->address,
            'phone'    => $tenant->phone,
            'email'    => $tenant->email,
            'currency' => $tenant->currency,
            'country'  => $settings['country'] ?? null,
            'theme'    => $settings['theme'] ?? [],
            'auteur'   => $user->name,
        ]);

        if (! $envoi['ok']) {
            return back()
                ->with('success', 'Établissement mis à jour dans la console.')
                ->with('warning', "L'application de l'établissement n'a pas reçu ces informations : {$envoi['message']} Enregistrez de nouveau la fiche pour les lui renvoyer.");
        }

        return back()->with('success', "Établissement mis à jour, dans la console et dans l'application.");
    }

    /**
     * Active/désactive des modules métier pour un établissement déjà
     * provisionné : régénère le docker-compose (même image) et recrée le
     * container applicatif pour que TENANT_MODULES soit repris en compte.
     */
    public function updateModules(Request $request, Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $request->validate(['modules' => ['nullable', 'array']]);

        // On ne garde que les modules valides réellement soumis. Une case décochée
        // n'envoie rien → le module disparaît de la liste (désactivation). On filtre
        // par intersection plutôt qu'avec Rule::in : une entrée vide/parasite ne doit
        // pas faire échouer toute la requête et laisser la désactivation sans effet.
        $allowed = \App\Support\ModuleCatalog::TOGGLE_KEYS;
        $modules = array_values(array_intersect($allowed, (array) $request->input('modules', [])));

        $modules = $this->applyModuleDependencies($modules);
        $tenant->update([
            'modules' => $modules,
            'api_enabled' => in_array('api', $modules, true),
            'website_enabled' => in_array('website', $modules, true),
            'grc_enabled' => in_array('grc', $modules, true),
        ]);

        if (empty($tenant->docker_image_tag)) {
            return back()->with('error', "Cet établissement n'est pas encore provisionné — les modules seront appliqués au premier provisioning.");
        }

        $logs = [];
        $log = function (string $step, string $message, string $level = 'info') use (&$logs) {
            $logs[] = "[{$level}] {$message}";
        };

        try {
            $provisioner->applyModules($tenant, $log);

            AuditLog::record(
                $user->id,
                'update_modules',
                "Modules mis à jour pour l'établissement {$tenant->name} : ".implode(', ', $tenant->modules ?: ['aucun']),
                'tech_admin',
                ['logs' => $logs]
            );

            return back()->with('success', 'Modules appliqués avec succès.');
        } catch (\RuntimeException $e) {
            return back()->with('error', "Échec de l'application des modules : ".$e->getMessage());
        }
    }

    /**
     * Met à jour le site vitrine vers la dernière image publiée sur le
     * registre (tag "latest"). Synchrone, comme updateModules — l'image du
     * site est légère, pas besoin du flux SSE utilisé pour l'application.
     */
    public function updateTenantWebsite(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $logs = [];
        $log = function (string $step, string $message, string $level = 'info') use (&$logs) {
            $logs[] = "[{$level}] {$message}";
        };

        try {
            $updated = $provisioner->updateWeb($tenant, $log);

            if (! $updated) {
                return back()->with('success', 'Le site est déjà à la dernière version.');
            }

            AuditLog::record(
                $user->id,
                'update_tenant_website',
                "Site vitrine mis à jour pour l'établissement {$tenant->name}",
                'tech_admin',
                ['logs' => $logs]
            );

            return back()->with('success', 'Site vitrine mis à jour avec succès.');
        } catch (\RuntimeException $e) {
            return back()->with('error', 'Échec de la mise à jour du site : '.$e->getMessage());
        }
    }

    /**
     * SSE endpoint : met à jour le site vitrine vers la dernière image publiée
     * (tag « latest »), en temps réel — même visualisation que la mise à jour
     * applicative. updateWeb() renvoie false quand le site est déjà à jour.
     */
    public function updateTenantWebsiteStream(Tenant $tenant, Request $request, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        set_time_limit(600);
        ini_set('max_execution_time', '600');

        return response()->stream(function () use ($tenant, $provisioner) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            ob_implicit_flush(true);

            $send = function (string $step, string $message, string $level = 'info') {
                // Chaque ligne streamée (dont les battements de cœur du pull)
                // repousse la limite d'exécution : une mise à jour longue sur une
                // connexion lente ne doit pas être coupée par le timer PHP tant
                // qu'elle progresse.
                set_time_limit(300);

                if (mb_strlen($message) > 3000) {
                    $message = mb_substr($message, 0, 3000).'…';
                }
                $isProgress = ($step === 'image_progress' || str_contains($step, 'progress') || str_starts_with($message, '⏳ Téléchargement en cours'));
                $payload = json_encode([
                    'step' => $step,
                    'message' => $message,
                    'level' => $level,
                    'time' => now()->format('H:i:s'),
                    'progress' => $isProgress,
                ]);
                echo "data: {$payload}\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            };

            try {
                $updated = $provisioner->updateWeb($tenant, $send);

                if (! $updated) {
                    $send('finished', 'Le site est déjà à la dernière version.', 'success');

                    return;
                }

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_website',
                    "Site vitrine mis à jour pour l'établissement {$tenant->name}",
                    'tech_admin'
                );

                $send('finished', 'Site vitrine mis à jour avec succès.', 'success');

            } catch (\Throwable $e) {
                $send('error', $e->getMessage(), 'error');

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_website_error',
                    "Échec de la mise à jour du site de {$tenant->name} : ".$e->getMessage(),
                    'tech_admin'
                );
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Met à jour le module GRC vers la dernière image publiée sur le registre
     * (tag « latest »). Synchrone, comme updateTenantWebsite — le flux SSE
     * ci-dessous reste le chemin utilisé par l'interface.
     */
    public function updateTenantGrc(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $logs = [];
        $log = function (string $step, string $message, string $level = 'info') use (&$logs) {
            $logs[] = "[{$level}] {$message}";
        };

        try {
            $updated = $provisioner->updateGrc($tenant, $log);

            if (! $updated) {
                return back()->with('success', 'Le module GRC est déjà à la dernière version.');
            }

            AuditLog::record(
                $user->id,
                'update_tenant_grc',
                "Module GRC mis à jour pour l'établissement {$tenant->name}",
                'tech_admin',
                ['logs' => $logs]
            );

            return back()->with('success', 'Module GRC mis à jour avec succès.');
        } catch (\RuntimeException $e) {
            return back()->with('error', 'Échec de la mise à jour du GRC : '.$e->getMessage());
        }
    }

    /**
     * SSE endpoint : met à jour le module GRC vers la dernière image publiée
     * (tag « latest »), en temps réel — même visualisation que les mises à
     * jour applicative et du site. updateGrc() renvoie false quand le module
     * est déjà à jour.
     */
    public function updateTenantGrcStream(Tenant $tenant, Request $request, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        set_time_limit(600);
        ini_set('max_execution_time', '600');

        return response()->stream(function () use ($tenant, $provisioner) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            ob_implicit_flush(true);

            $send = function (string $step, string $message, string $level = 'info') {
                // Chaque ligne streamée repousse la limite d'exécution : une
                // mise à jour longue ne doit pas être coupée par le timer PHP
                // tant qu'elle progresse.
                set_time_limit(300);

                if (mb_strlen($message) > 3000) {
                    $message = mb_substr($message, 0, 3000).'…';
                }
                $isProgress = ($step === 'image_progress' || str_contains($step, 'progress') || str_starts_with($message, '⏳ Téléchargement en cours'));
                $payload = json_encode([
                    'step' => $step,
                    'message' => $message,
                    'level' => $level,
                    'time' => now()->format('H:i:s'),
                    'progress' => $isProgress,
                ]);
                echo "data: {$payload}\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            };

            try {
                $updated = $provisioner->updateGrc($tenant, $send);

                if (! $updated) {
                    $send('finished', 'Le module GRC est déjà à la dernière version.', 'success');

                    return;
                }

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_grc',
                    "Module GRC mis à jour pour l'établissement {$tenant->name}",
                    'tech_admin'
                );

                $send('finished', 'Module GRC mis à jour avec succès.', 'success');

            } catch (\Throwable $e) {
                $send('error', $e->getMessage(), 'error');

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_grc_error',
                    "Échec de la mise à jour du GRC de {$tenant->name} : ".$e->getMessage(),
                    'tech_admin'
                );
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Règle métier (PLAN_REALISATION_ARCHITECTURE.md, Phase 3) : le site
     * vitrine consomme l'API applicative de l'établissement, donc l'activer
     * force "api" — mais l'inverse n'est pas vrai, activer l'API seule ne
     * provisionne pas de site. Appliquée ici plutôt que côté vue seule
     * (Alpine) pour ne pas dépendre du JS client.
     */
    private function applyModuleDependencies(array $modules): array
    {
        // Activer le site web OU le module GRC active automatiquement le module API
        if ((in_array('website', $modules, true) || in_array('grc', $modules, true)) && ! in_array('api', $modules, true)) {
            $modules[] = 'api';
        }

        return $modules;
    }

    /**
     * Enregistre le contenu marketing du site vitrine (module website).
     * Pur stockage côté pms (colonne site_content) — pas d'action Docker,
     * contrairement aux modules : le site le récupère à l'exécution via
     * publicSiteContent(), pas besoin de recréer de container.
     */
    public function updateSiteContent(Request $request, Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }

        // Trois profils peuvent éditer ce contenu : l'administrateur technique,
        // le propriétaire de l'établissement, et l'éditeur qui y est rattaché.
        // Ce dernier est borné à SON établissement — la comparaison sur
        // tenant_id est ce qui l'empêche d'atteindre le site d'un autre.
        $autorise = $user->isTechAdmin()
            || $tenant->owner_id === $user->id
            || ($user->isSiteEditor() && $user->tenant_id === $tenant->id);

        if (! $autorise) {
            abort(403, "Vous n'avez pas l'autorisation de modifier le contenu de ce site.");
        }

        // Règles de validation dérivées du schéma (une entrée par champ)
        $rules = [
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            // Onglet Identité du site : édite la fiche du tenant elle-même
            'identity_logo' => ['nullable', 'image', 'max:2048'],
            'identity_remove_logo' => ['nullable'],
            'identity_phone' => ['nullable', 'string', 'max:30'],
            'identity_email' => ['nullable', 'email', 'max:255'],
            'identity_address' => ['nullable', 'string', 'max:255'],
        ];
        foreach (SiteContentSchema::pages() as $pageKey => $page) {
            foreach ($page['sections'] as $sectionKey => $section) {
                foreach ($section['fields'] as $fieldKey => $field) {
                    $input = "pages.{$pageKey}.{$sectionKey}.{$fieldKey}";
                    $file = "pages_files.{$pageKey}.{$sectionKey}.{$fieldKey}";
                    switch ($field['type']) {
                        case 'text':
                            $rules[$input] = ['nullable', 'string', 'max:255'];
                            break;
                        case 'textarea':
                        case 'items':
                            $rules[$input] = ['nullable', 'string', 'max:8000'];
                            break;
                        case 'image':
                            $rules[$file] = ['nullable', 'image', 'max:4096'];
                            break;
                        case 'images':
                            $rules[$file] = ['nullable', 'array'];
                            $rules["{$file}.*"] = ['image', 'max:4096'];
                            break;
                    }
                }
            }
        }
        $request->validate($rules);

        $content = $tenant->site_content ?? [];
        $existing = SiteContentSchema::hydrate($content);
        $storage = Storage::disk('public');
        $pages = [];

        foreach (SiteContentSchema::pages() as $pageKey => $page) {
            foreach ($page['sections'] as $sectionKey => $section) {
                $in = (array) $request->input("pages.{$pageKey}.{$sectionKey}", []);
                $cur = $existing[$pageKey][$sectionKey];
                $out = ['enabled' => ! empty($in['enabled'])];

                foreach ($section['fields'] as $fieldKey => $field) {
                    switch ($field['type']) {
                        case 'text':
                        case 'textarea':
                            $value = trim((string) ($in[$fieldKey] ?? ''));
                            $out[$fieldKey] = $value === '' ? null : $value;
                            break;

                        case 'items':
                            $out[$fieldKey] = SiteContentSchema::parseItems($in[$fieldKey] ?? null, $field['keys']);
                            break;

                        case 'image':
                            $path = $cur[$fieldKey];
                            if (! empty($in["remove_{$fieldKey}"]) && $path) {
                                $storage->delete($path);
                                $path = null;
                            }
                            if ($file = $request->file("pages_files.{$pageKey}.{$sectionKey}.{$fieldKey}")) {
                                if ($path) {
                                    $storage->delete($path);
                                }
                                $path = $file->store('site', 'public');
                            }
                            $out[$fieldKey] = $path;
                            break;

                        case 'images':
                            $paths = $cur[$fieldKey];
                            $remove = array_filter((array) ($in["remove_{$fieldKey}"] ?? []));
                            if ($remove) {
                                foreach ($remove as $p) {
                                    $storage->delete($p);
                                }
                                $paths = array_values(array_diff($paths, $remove));
                            }
                            foreach ((array) $request->file("pages_files.{$pageKey}.{$sectionKey}.{$fieldKey}", []) as $file) {
                                $paths[] = $file->store('site', 'public');
                            }
                            $out[$fieldKey] = $paths;
                            break;
                    }
                }

                $pages[$pageKey][$sectionKey] = $out;
            }
        }

        $content['pages'] = $pages;
        $content['seo'] = [
            'title' => $request->input('seo_title') ?: null,
            'description' => $request->input('seo_description') ?: null,
        ];

        // Miroir de l'ancien format à plat : la version du site actuellement
        // déployée chez les établissements lit encore hero/about/contact/
        // gallery au premier niveau (voir publicSiteContent).
        $content['hero'] = [
            'title' => $pages['home']['hero']['title'],
            'subtitle' => $pages['home']['hero']['subtitle'],
            'cta_label' => $pages['home']['hero']['cta_label'],
            'background_image' => $pages['home']['hero']['background_image'],
        ];
        $content['about'] = [
            'title' => $pages['home']['philosophy']['title'],
            'body' => $pages['home']['philosophy']['body'],
        ];
        $content['contact'] = [
            'intro' => $pages['contact']['info']['intro'],
            'hours' => $pages['contact']['info']['hours'],
        ];
        $content['gallery'] = $pages['home']['instagram']['images'];

        // Identité du site : coordonnées et logo vivent sur la fiche du
        // tenant (mêmes champs que la création / l'onglet Informations),
        // pas dans site_content — une seule source de vérité.
        $settings = $tenant->settings ?? [];

        if ($request->boolean('identity_remove_logo') && ! empty($settings['logo'])) {
            $storage->delete($settings['logo']);
            $settings['logo'] = null;
        }

        if ($file = $request->file('identity_logo')) {
            if (! empty($settings['logo'])) {
                $storage->delete($settings['logo']);
            }
            $settings['logo'] = $file->store('logos', 'public');
        }

        $tenant->update([
            'site_content' => $content,
            'settings' => $settings,
            'phone' => $request->input('identity_phone') ?: null,
            'email' => $request->input('identity_email') ?: null,
            'address' => $request->input('identity_address') ?: null,
        ]);

        AuditLog::record($user->id, 'update_site_content', "Contenu du site mis à jour pour l'établissement {$tenant->name}", 'tech_admin');

        return back()->with('success', 'Contenu du site enregistré.');
    }

    /**
     * API publique (lecture seule, pas d'auth) : contenu marketing d'un
     * établissement, consommée par wetchah_site. Résout les images en URLs
     * absolues — le storage vit dans pms, pas dans le container du site.
     */
    public function publicSiteContent(Tenant $tenant)
    {
        $content = $tenant->site_content ?? [];
        $absolute = fn (?string $path) => $path
            ? rtrim(config('app.url'), '/').'/storage/'.ltrim($path, '/')
            : null;

        // Structure par pages/sections (nouveau format à onglets), images
        // résolues en URLs absolues via le schéma.
        $pages = SiteContentSchema::hydrate($content);
        foreach (SiteContentSchema::pages() as $pageKey => $page) {
            foreach ($page['sections'] as $sectionKey => $section) {
                foreach ($section['fields'] as $fieldKey => $field) {
                    if ($field['type'] === 'image') {
                        $pages[$pageKey][$sectionKey][$fieldKey] = $absolute($pages[$pageKey][$sectionKey][$fieldKey]);
                    } elseif ($field['type'] === 'images') {
                        $pages[$pageKey][$sectionKey][$fieldKey] = array_map($absolute, $pages[$pageKey][$sectionKey][$fieldKey]);
                    }
                }
            }
        }

        return response()->json([
            'name' => $tenant->name,
            // Logo importé à la création de l'établissement (stocké côté pms,
            // servi au site en URL absolue comme toutes les images du CMS).
            'logo' => $absolute($tenant->settings['logo'] ?? null),
            // Clés à plat conservées pour la version du site déjà déployée
            'hero' => [
                'title' => $content['hero']['title'] ?? null,
                'subtitle' => $content['hero']['subtitle'] ?? null,
                'cta_label' => $content['hero']['cta_label'] ?? null,
                'background_image' => $absolute($content['hero']['background_image'] ?? null),
            ],
            'about' => [
                'title' => $content['about']['title'] ?? null,
                'body' => $content['about']['body'] ?? null,
            ],
            'contact' => [
                'intro' => $content['contact']['intro'] ?? null,
                'hours' => $content['contact']['hours'] ?? null,
                'address' => $tenant->address,
                'phone' => $tenant->phone,
                'email' => $tenant->email,
            ],
            'gallery' => collect($content['gallery'] ?? [])->map($absolute)->all(),
            'seo' => [
                'title' => $content['seo']['title'] ?? $tenant->name,
                'description' => $content['seo']['description'] ?? null,
            ],
            'pages' => $pages,
        ]);
    }

    public function destroyTenant(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $logs = [];
        $log = function (string $step, string $message, string $level = 'info') use (&$logs) {
            $logs[] = "[{$level}] {$message}";
        };

        try {
            // 1. Nettoyer l'infrastructure Docker
            $provisioner->delete($tenant, $log);

            $tenantName = $tenant->name;
            $tenantSlug = $tenant->slug;

            // 2. Supprimer de la base globale SQLite
            $tenant->delete();

            // 3. Loguer dans l'audit log
            AuditLog::record(
                $user->id,
                'delete_tenant',
                "Suppression définitive de l'établissement {$tenantName} (slug: {$tenantSlug}) et de toutes ses ressources",
                'tech_admin',
                ['logs' => $logs]
            );

            return redirect()
                ->route('tech.dashboard', ['tab' => 'tenants'])
                ->with('success', "L'établissement « {$tenantName} » a été supprimé définitivement avec toutes ses ressources Docker.");

        } catch (\Exception $e) {
            Log::error("Failed to delete tenant {$tenant->name}: ".$e->getMessage());

            return back()->with('error', 'Une erreur est survenue lors de la suppression : '.$e->getMessage());
        }
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Actions Docker — déléguées à TenantProvisioningService
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * SSE endpoint : provisionne un tenant en temps réel.
     * Le client JS se connecte à cette route après la création du tenant.
     */
    public function provisionTenantStream(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        // Augmenter le temps d'exécution max pour le provisioning (10 min)
        set_time_limit(600);
        ini_set('max_execution_time', '600');

        return response()->stream(function () use ($tenant, $provisioner) {
            // Désactiver le buffering de sortie pour SSE
            if (ob_get_level()) {
                ob_end_clean();
            }
            ob_implicit_flush(true);

            $send = function (string $step, string $message, string $level = 'info') {
                // Tronquer les messages très longs pour éviter le débordement du cadre de logs
                if (mb_strlen($message) > 3000) {
                    $message = mb_substr($message, 0, 3000).'…';
                }
                $isProgress = ($step === 'image_progress' || str_contains($step, 'progress') || str_starts_with($message, '⏳ Téléchargement en cours'));
                $payload = json_encode([
                    'step' => $step,
                    'message' => $message,
                    'level' => $level,
                    'time' => now()->format('H:i:s'),
                    'progress' => $isProgress,
                ]);
                echo "data: {$payload}\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            };

            try {
                $provisioner->provision($tenant, $send);

                AuditLog::record(
                    Auth::id(),
                    'provision_tenant',
                    "Provisioning Docker terminé pour l'établissement {$tenant->name}",
                    'tech_admin'
                );

                // Données de démonstration, si la case a été cochée à la
                // création. Après le provisioning seulement : les migrations
                // doivent avoir créé les tables. Un échec ici n'invalide pas le
                // provisioning — l'établissement reste utilisable, vide.
                if (($tenant->settings['seed_demo_data'] ?? false) === true) {
                    try {
                        $resultat = app(DemoDataService::class)->install($tenant, $send);

                        AuditLog::record(
                            Auth::id(),
                            'seed_demo_data',
                            "Données de démonstration installées pour {$tenant->name} ({$resultat['total']} enregistrements)",
                            'tech_admin'
                        );
                    } catch (\Throwable $e) {
                        $send('warning', "Données de démonstration non installées : {$e->getMessage()}", 'error');
                    } finally {
                        // L'intention est consommée : une mise à jour ultérieure
                        // ne doit pas réinstaller le jeu à l'insu de l'exploitant.
                        $reglages = $tenant->settings ?? [];
                        unset($reglages['seed_demo_data']);
                        $tenant->update(['settings' => $reglages]);
                    }
                }

                $send('finished', 'Provisioning terminé avec succès.', 'success');

            } catch (\Throwable $e) {
                $tenant->update(['docker_status' => 'error']);
                $send('error', $e->getMessage(), 'error');

                AuditLog::record(
                    Auth::id(),
                    'provision_error',
                    "Échec du provisioning pour {$tenant->name} : ".$e->getMessage(),
                    'tech_admin'
                );
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Liste les versions (tags) disponibles sur le registre GHCR, pour le
     * sélecteur de mise à jour côté UI TECH.
     */
    public function availableVersions(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        return response()->json([
            'current' => $tenant->docker_image_tag,
            'tags' => $provisioner->listAvailableVersions(),
        ]);
    }

    /**
     * SSE endpoint : met à jour un établissement déjà provisionné vers le
     * tag choisi (?tag=...), en temps réel.
     */
    public function updateTenantVersionStream(Tenant $tenant, Request $request, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $tag = $request->query('tag');
        if (! $tag) {
            abort(422, 'Le paramètre "tag" est requis.');
        }

        set_time_limit(600);
        ini_set('max_execution_time', '600');

        return response()->stream(function () use ($tenant, $tag, $provisioner) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            ob_implicit_flush(true);

            $send = function (string $step, string $message, string $level = 'info') {
                // Chaque ligne streamée (dont les battements de cœur du pull, ~5s)
                // repousse la limite d'exécution : une mise à jour longue sur une
                // connexion lente ne doit pas être coupée par le timer PHP, tant
                // qu'elle progresse.
                set_time_limit(300);

                if (mb_strlen($message) > 3000) {
                    $message = mb_substr($message, 0, 3000).'…';
                }
                $isProgress = ($step === 'image_progress' || str_contains($step, 'progress') || str_starts_with($message, '⏳ Téléchargement en cours'));
                $payload = json_encode([
                    'step' => $step,
                    'message' => $message,
                    'level' => $level,
                    'time' => now()->format('H:i:s'),
                    'progress' => $isProgress,
                ]);
                echo "data: {$payload}\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }
                flush();
            };

            try {
                $provisioner->update($tenant, $tag, $send);

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_version',
                    "Mise à jour de l'établissement {$tenant->name} vers le tag « {$tag} »",
                    'tech_admin'
                );

                $send('finished', 'Mise à jour terminée avec succès.', 'success');

            } catch (\Throwable $e) {
                $tenant->update(['docker_status' => 'error']);
                $send('error', $e->getMessage(), 'error');

                AuditLog::record(
                    Auth::id(),
                    'update_tenant_version_error',
                    "Échec de la mise à jour de {$tenant->name} vers « {$tag} » : ".$e->getMessage(),
                    'tech_admin'
                );
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function startTenant(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $logs = [];
        $log = function (string $step, string $message, string $level = 'info') use (&$logs) {
            $logs[] = "[{$level}] {$message}";
        };

        try {
            $provisioner->start($tenant, $log);
            $tenant->update(['docker_status' => 'running']);

            AuditLog::record(Auth::id(), 'start_tenant',
                "Démarrage du container pour l'établissement {$tenant->name}", 'tech_admin');

            return back()->with('success', "Container de « {$tenant->name} » démarré.");

        } catch (\Throwable $e) {
            $tenant->update(['docker_status' => 'error']);

            return back()->with('error', 'Erreur au démarrage : '.$e->getMessage());
        }
    }

    public function stopTenant(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $log = fn () => null;
        $provisioner->stop($tenant, $log);
        $tenant->update(['docker_status' => 'stopped']);

        AuditLog::record(Auth::id(), 'stop_tenant',
            "Arrêt du container pour l'établissement {$tenant->name}", 'tech_admin');

        return back()->with('success', "Container de « {$tenant->name} » arrêté.");
    }

    public function restartTenant(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $log = fn () => null;
        $provisioner->restart($tenant, $log);
        $tenant->update(['docker_status' => 'running']);

        AuditLog::record(Auth::id(), 'restart_tenant',
            "Redémarrage du container pour l'établissement {$tenant->name}", 'tech_admin');

        return back()->with('success', "Container de « {$tenant->name} » redémarré.");
    }

    /**
     * Calcule l'estimation volumétrique et valide le paramétrage depuis la modale démo.
     */
    public function estimateDemoData(Request $request, Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $modules = DemoConfiguration::activeModules($tenant);
        $config = DemoConfiguration::validate($request->all(), $modules);

        return response()->json([
            'valid' => true,
            'config' => $config,
            'estimate' => DemoConfiguration::estimateVolume($config, $modules),
            'active_modules' => $modules,
        ]);
    }

    /**
     * Sauvegarde les paramètres du jeu de démonstration sans lancer la génération.
     */
    public function saveDemoConfig(Request $request, Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $modules = DemoConfiguration::activeModules($tenant);
        $config = DemoConfiguration::validate($request->all(), $modules);
        DemoConfiguration::saveToTenant($tenant, $config);

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'config' => $config,
                'estimate' => DemoConfiguration::estimateVolume($config, $modules),
            ]);
        }

        return back()->with('success', "Paramètres de démonstration enregistrés pour « {$tenant->name} ».");
    }

    /**
     * Statut en temps réel d'une exécution asynchrone de génération ou de purge.
     */
    public function demoRunStatus(Tenant $tenant, DemoGenerationRun $run)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin() || (int) $run->tenant_id !== (int) $tenant->id) {
            abort(403);
        }

        return response()->json([
            'id' => $run->id,
            'action' => $run->action,
            'status' => $run->status,
            'progress' => $run->progress,
            'current_step' => $run->current_step,
            'logs' => $run->logs ?? [],
            'result' => $run->result,
            'error_message' => $run->error_message,
        ]);
    }

    /**
     * Installe ou régénère le jeu de démonstration dans un établissement déjà provisionné.
     *
     * Rejouable : les seeders ne recréent jamais ce qui existe déjà. Accepte une
     * configuration paramétrée (capacités, profil, graine, période, taux d'occupation)
     * et l'enregistre sur l'établissement.
     */
    public function seedDemoData(Request $request, Tenant $tenant, DemoDataService $demo)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        if ($tenant->docker_status !== 'running') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => "Le container de « {$tenant->name} » doit être démarré pour installer les données.",
                ], 422);
            }

            return back()->with('error', "Le container de « {$tenant->name} » doit être démarré pour installer les données.");
        }

        $modules = DemoConfiguration::activeModules($tenant);
        $rawInput = $request->except(['_token']);
        $config = $rawInput !== []
            ? DemoConfiguration::validate($rawInput, $modules)
            : DemoConfiguration::forTenant($tenant);

        DemoConfiguration::saveToTenant($tenant, $config);

        if ($request->expectsJson() && Schema::hasTable('demo_generation_runs')) {
            $run = DemoGenerationRun::create([
                'tenant_id' => $tenant->id,
                'action' => DemoGenerationRun::ACTION_INSTALL,
                'status' => DemoGenerationRun::STATUS_PENDING,
                'progress' => 0,
                'current_step' => 'En file d’attente…',
                'config' => $config,
                'logs' => [],
                'initiated_by' => Auth::id(),
            ]);

            if (config('queue.default') === 'sync') {
                DemoGenerationJob::dispatchSync($run->id);
            } else {
                DemoGenerationJob::dispatch($run->id);
                $this->assurerExecutionArrierePlan($run->id);
            }

            $run->refresh();

            return response()->json([
                'run_id' => $run->id,
                'status' => $run->status,
                'status_url' => route('tech.establishments.demo-data.status', [$tenant, $run]),
            ], 202);
        }

        $lignes = [];
        $log = function (string $etape, string $message, string $niveau = 'info') use (&$lignes) {
            $lignes[] = $message;
        };

        try {
            $resultat = $demo->install($tenant, $log, $config);
            app(TenantDatabase::class)->syncUsersCount($tenant);

            AuditLog::record(
                Auth::id(),
                'seed_demo_data',
                "Données de démonstration installées pour {$tenant->name} ({$resultat['total']} enregistrements)",
                'tech_admin',
                ['logs' => $lignes, 'config' => $config]
            );

            return back()->with('success', $resultat['total'] > 0
                ? "{$resultat['total']} enregistrement(s) de démonstration installés dans « {$tenant->name} »."
                : "« {$tenant->name} » possédait déjà l'ensemble du jeu de démonstration : rien à ajouter.");

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            AuditLog::record(
                Auth::id(),
                'seed_demo_error',
                "Échec de l'installation des données de démonstration pour {$tenant->name} : ".$e->getMessage(),
                'tech_admin'
            );

            return back()->with('error', "Installation impossible : {$e->getMessage()}");
        }
    }

    /**
     * Si aucun worker queue:work n'est actif (ex. container non reconstruit), lance
     * le job en arrière-plan via artisan demo:run-job pour ne jamais bloquer la file.
     */
    private function assurerExecutionArrierePlan(int $runId): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }

        $workerActif = trim((string) @shell_exec('pgrep -f "artisan queue:work" 2>/dev/null'));
        if ($workerActif !== '') {
            return;
        }

        $artisan = escapeshellarg(base_path('artisan'));
        $logFile = escapeshellarg(storage_path("logs/demo-run-{$runId}.log"));
        @exec("nohup php {$artisan} demo:run-job {$runId} > {$logFile} 2>&1 &");
    }

    /**
     * Retire le jeu de démonstration d'un établissement.
     *
     * Action destructive, donc bornée : seuls les enregistrements portant un
     * marqueur d'installation sont éligibles, et le catalogue encore utilisé
     * par des données réelles est conservé (voir Demo\Purger).
     */
    public function purgeDemoData(Tenant $tenant, DemoDataService $demo)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        if ($tenant->docker_status !== 'running') {
            return back()->with('error', "Le container de « {$tenant->name} » doit être démarré pour retirer les données.");
        }

        $lignes = [];
        $log = function (string $etape, string $message, string $niveau = 'info') use (&$lignes) {
            $lignes[] = $message;
        };

        try {
            $resultat = $demo->purge($tenant, $log);
            app(TenantDatabase::class)->syncUsersCount($tenant);

            AuditLog::record(
                Auth::id(),
                'purge_demo_data',
                "Données de démonstration retirées de {$tenant->name} ({$resultat['total']} enregistrements)",
                'tech_admin',
                ['logs' => $lignes]
            );

            $message = $resultat['total'] > 0
                ? "{$resultat['total']} enregistrement(s) de démonstration retirés de « {$tenant->name} »."
                : "Aucune donnée de démonstration à retirer dans « {$tenant->name} ».";

            // Ce qui a été épargné se dit à l'écran : sans cela, l'utilisateur
            // croit la purge incomplète en retrouvant des chambres fictives.
            if ($resultat['kept'] !== []) {
                $message .= ' Conservé — '.implode(' ', $resultat['kept']);
            }

            return back()->with('success', $message);

        } catch (\Throwable $e) {
            AuditLog::record(
                Auth::id(),
                'purge_demo_error',
                "Échec du retrait des données de démonstration pour {$tenant->name} : ".$e->getMessage(),
                'tech_admin'
            );

            return back()->with('error', "Retrait impossible : {$e->getMessage()}");
        }
    }

    public function provisionTenant(Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        // Relance (ex: après un échec) : repasse en 'creating' pour que la
        // page affiche à nouveau le widget SSE, comme à la création initiale.
        $tenant->update(['docker_status' => 'creating']);

        return redirect()
            ->route('tech.establishments.show', $tenant)
            ->with('start_provisioning', true);
    }

    public function healthCheckTenant(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $health = $provisioner->health($tenant);

        // Sync docker_status en base
        $newStatus = $health['healthy'] ? 'running' : ($health['app_status'] === 'absent' ? 'stopped' : $health['app_status']);
        $tenant->update(['docker_status' => $newStatus, 'last_health_check' => now()]);

        return response()->json($health);
    }

    /**
     * Support — Mode lecture : diagnostic en lecture seule d'un établissement
     * (état Docker, dernière activité, comptes, réservations), sans jamais
     * écrire dans sa base. Consommé en AJAX quand un établissement est
     * sélectionné dans l'onglet Support.
     */
    public function supportDiagnostic(Tenant $tenant, TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $health = $provisioner->health($tenant);

        $diagnostic = [
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'is_active' => (bool) $tenant->is_active,
            'provisioned' => (bool) $tenant->provisioned_at,
            'provisioned_at' => $tenant->provisioned_at?->format('d/m/Y H:i'),
            'docker_status' => $tenant->docker_status,
            'app_status' => $health['app_status'],
            'db_status' => $health['db_status'],
            'web_status' => $health['web_status'] ?? null,
            'grc_status' => $health['grc_status'] ?? null,
            'has_website' => in_array('website', $tenant->modules ?? [], true),
            'has_grc' => in_array('grc', $tenant->modules ?? [], true),
            'modules' => $tenant->modules ?? [],
            'app_url' => \App\Support\PublicUrl::forPort($tenant->app_port),
            'grc_url' => \App\Support\PublicUrl::forPort($tenant->grc_port),
            'image_tag' => $tenant->docker_image_tag,
            'web_image_tag' => $tenant->web_image_tag,
            'grc_image_tag' => $tenant->grc_image_tag,
            'last_health' => $tenant->last_health_check?->diffForHumans(),
            'reachable' => false,
            'users' => null,
            'active_users' => null,
            'bookings_total' => null,
            'bookings_today' => null,
            'last_booking' => null,
        ];

        if ($tenant->provisioned_at && $health['db_status'] === 'running') {
            try {
                $pdo = $this->connectToTenantDatabase($tenant);
                $diagnostic['reachable'] = true;
                $diagnostic['users'] = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                $diagnostic['active_users'] = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_active = true')->fetchColumn();
                $diagnostic['bookings_total'] = (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
                $diagnostic['bookings_today'] = (int) $pdo->query('SELECT COUNT(*) FROM bookings WHERE created_at::date = CURRENT_DATE')->fetchColumn();
                $last = $pdo->query('SELECT created_at FROM bookings ORDER BY created_at DESC LIMIT 1')->fetchColumn();
                $diagnostic['last_booking'] = $last ? Carbon::parse($last)->diffForHumans() : null;
            } catch (\Exception $e) {
                $diagnostic['reachable'] = false;
            }
        }

        AuditLog::record($user->id, 'support_read', "Consultation du diagnostic support de l'établissement {$tenant->name}", 'support', ['slug' => $tenant->slug]);

        return response()->json($diagnostic);
    }

    /**
     * Support — Mode assistance : ouvre une session d'assistance auditée sur
     * un établissement. Exige une justification (motif). Génère un jeton
     * signé (HMAC) que le endpoint /assistance/enter de l'application tenant
     * vérifie pour ouvrir une session support temporaire. Rien n'est écrit
     * dans la base du tenant depuis pms — c'est le tenant qui consomme le
     * jeton.
     */
    public function assistanceOpen(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'tenant_id' => ['required', 'exists:tenants,id'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $tenant = Tenant::findOrFail($validated['tenant_id']);

        if (! $tenant->provisioned_at) {
            return back()->with('error', "Cet établissement n'est pas encore provisionné.");
        }

        if (app(\App\Services\TenantSecrets::class)->current($tenant, \App\Services\TenantSecrets::ASSISTANCE) === '') {
            return back()->with('error', "Aucun secret d'assistance n'est connu pour cet établissement.");
        }

        $ttl = (int) config('assistance.ttl_minutes', 30);
        $expires = now()->addMinutes($ttl);

        $session = AssistanceSession::create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'reason' => $validated['reason'],
            'token' => Str::random(48),
            'status' => 'active',
            'expires_at' => $expires,
        ]);

        AuditLog::record(
            $user->id,
            'assistance_open',
            "Ouverture d'une session d'assistance sur {$tenant->name} — motif : {$validated['reason']}",
            'support',
            ['slug' => $tenant->slug, 'session' => $session->token, 'expires_at' => $expires->toIso8601String()]
        );

        return back()->with('success', "Session d'assistance ouverte sur « {$tenant->name} » (valable {$ttl} min).");
    }

    /**
     * Support — liste des sessions d'assistance (onglet Mode assistance).
     * Passe paresseusement en 'expired' les sessions actives échues, et
     * expose l'URL d'entrée pour les sessions encore vivantes.
     */
    public function assistanceList()
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        AssistanceSession::where('status', 'active')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        $sessions = AssistanceSession::with(['tenant', 'user'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(function (AssistanceSession $s) {
                $live = $s->isLive();

                return [
                    'id' => $s->id,
                    'tenant' => $s->tenant?->name ?? '—',
                    'slug' => $s->tenant?->slug,
                    'admin' => $s->user?->name ?? '—',
                    'reason' => $s->reason,
                    'status' => $s->status,
                    'live' => $live,
                    'expires_at' => $s->expires_at?->format('d/m/Y H:i'),
                    'expires_in' => $live ? $s->expires_at->diffForHumans() : null,
                    'opened_at' => $s->created_at?->format('d/m/Y H:i'),
                    'entry_url' => $s->entryUrl(),
                ];
            });

        return response()->json(['sessions' => $sessions]);
    }

    /**
     * Support — clôture (révocation) manuelle d'une session d'assistance.
     */
    public function assistanceRevoke(AssistanceSession $session)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        if ($session->status === 'active') {
            $session->update(['status' => 'revoked', 'closed_at' => now()]);

            AuditLog::record(
                $user->id,
                'assistance_revoke',
                "Clôture de la session d'assistance sur {$session->tenant?->name}",
                'support',
                ['slug' => $session->tenant?->slug, 'session' => $session->token]
            );
        }

        return back()->with('success', "Session d'assistance clôturée.");
    }

    /**
     * Support — Logs applicatifs : journal d'activité lu dans la table
     * audit_logs de l'application de chaque établissement (wetchah_app) —
     * connexions et actions internes, avec l'utilisateur concerné. Sans
     * filtre d'établissement, agrège tous les tenants joignables. Lecture
     * seule, timeout court par base, une base injoignable est signalée.
     */
    public function supportAppLogs(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $tenantsQuery = Tenant::query()->whereNotNull('provisioned_at')->orderBy('name');
        if ($request->filled('slug')) {
            $tenantsQuery->where('slug', $request->string('slug'));
        }
        $tenants = $tenantsQuery->get();

        $perTenant = max(20, (int) ceil(120 / max(1, $tenants->count())));
        $logs = [];
        $unreachable = [];

        foreach ($tenants as $tenant) {
            try {
                $pdo = $this->connectToTenantDatabase($tenant);

                // Rôle principal : la première affectation. La colonne
                // users.role a disparu des établissements à jour ; seuls ceux
                // d'avant les affectations multiples n'ont qu'elle.
                $requete = static function (string $role) use ($pdo, $perTenant): \PDOStatement {
                    $stmt = $pdo->prepare(
                        "SELECT a.id, a.event_type, a.action, a.module, a.ip_address, a.created_at, u.name AS user_name, {$role} AS user_role
                         FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
                         ORDER BY a.created_at DESC LIMIT :lim"
                    );
                    $stmt->bindValue(':lim', $perTenant, \PDO::PARAM_INT);
                    $stmt->execute();

                    return $stmt;
                };

                try {
                    $stmt = $requete('(SELECT r.slug FROM role_user ru JOIN roles r ON r.id = ru.role_id WHERE ru.user_id = u.id ORDER BY ru.id LIMIT 1)');
                } catch (\PDOException $e) {
                    $stmt = $requete('u.role');
                }

                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $logs[] = [
                        'tenant' => $tenant->name,
                        'slug' => $tenant->slug,
                        'event_type' => $r['event_type'],
                        'action' => $r['action'],
                        'module' => $r['module'],
                        'ip' => $r['ip_address'],
                        'user' => $r['user_name'] ?? 'Système / anonyme',
                        'role' => $r['user_role'],
                        'at' => Carbon::parse($r['created_at'])->format('d/m/Y H:i:s'),
                        'ts' => Carbon::parse($r['created_at'])->timestamp,
                        'ago' => Carbon::parse($r['created_at'])->diffForHumans(),
                    ];
                }
            } catch (\Exception $e) {
                $unreachable[] = $tenant->name;
            }
        }

        // Tri global décroissant puis plafond commun
        usort($logs, fn ($a, $b) => $b['ts'] <=> $a['ts']);
        $logs = array_slice($logs, 0, 200);

        return response()->json([
            'logs' => $logs,
            'unreachable' => $unreachable,
            'count' => count($logs),
            'generated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Support — Historique des interventions : journal des actions sensibles
     * effectuées par les admins TECH (provisioning, arrêts, mises à jour,
     * modules, suppressions, consultations support). Filtrable par
     * établissement. Lecture seule du journal d'audit de pms.
     */
    public function supportInterventions(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        // Actions considérées comme des interventions (vs simple navigation)
        $interventionEvents = [
            'create_tenant', 'delete_tenant', 'update_tenant',
            'start_tenant', 'stop_tenant', 'restart_tenant',
            'update_modules', 'update_tenant_version', 'update_tenant_version_error',
            'update_tenant_website', 'update_site_content', 'create_manager',
            'support_read',
        ];

        $query = AuditLog::with('user')
            ->whereIn('event_type', $interventionEvents)
            ->latest();

        if ($request->filled('slug')) {
            $slug = $request->string('slug');
            $query->where(function ($q) use ($slug) {
                $q->where('description', 'like', '%'.$slug.'%')
                    ->orWhere('payload', 'like', '%"'.$slug.'"%');
            });
        }

        $logs = $query->limit(80)->get()->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'event_type' => $log->event_type,
            'description' => $log->description,
            'actor' => $log->user?->name ?? 'Système',
            'at' => $log->created_at?->format('d/m/Y H:i'),
            'ago' => $log->created_at?->diffForHumans(),
        ]);

        return response()->json(['interventions' => $logs]);
    }

    /**
     * Rôles par établissement (onglet Rôles), lus en direct.
     *
     * Le référentiel n'est plus recopié dans la console : il vit dans le code
     * de chaque établissement, qui l'annonce par son API (matrice v2) avec le
     * nombre de comptes actifs par rôle. Un établissement d'avant la v2 est
     * compté par sa colonne héritée users.role, comme avant. Une base
     * injoignable est signalée plutôt que bloquante. Consommé en AJAX.
     */
    public function rolesDistribution(PermissionMatrixClient $matrices)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $referentiel = [];
        $rows = [];
        $totals = [];
        $unknownTotal = 0;

        foreach (Tenant::orderBy('name')->get() as $tenant) {
            $row = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'url' => route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'users']),
                'matrice_url' => route('tech.establishments.permissions', ['tenant' => $tenant]),
                'reachable' => false,
                'version' => null,
                'roles' => [],
                'unknown' => 0,
                'total' => 0,
            ];

            if (! $tenant->provisioned_at) {
                $rows[] = $row;

                continue;
            }

            $matrice = $matrices->fetch($tenant);

            if ($matrice !== null && (int) ($matrice['version'] ?? 1) >= 2) {
                $connus = [];
                foreach ($matrice['roles'] ?? [] as $role) {
                    $connus[] = $role['slug'];
                    // Le plus récent l'emporte : un établissement à jour décrit
                    // mieux un rôle qu'un autre en retard.
                    $referentiel[$role['slug']] = [
                        'slug' => $role['slug'],
                        'name' => $role['name'],
                        'description' => $role['description'] ?? null,
                        'level' => $role['level'] ?? null,
                        'module' => $role['module'] ?? null,
                        'statut' => $role['statut'] ?? 'actif',
                    ];
                    if (($role['titulaires'] ?? 0) > 0) {
                        $row['roles'][$role['slug']] = (int) $role['titulaires'];
                        $totals[$role['slug']] = ($totals[$role['slug']] ?? 0) + (int) $role['titulaires'];
                    }
                }

                foreach ($matrice['comptes'] ?? [] as $compte) {
                    if (! ($compte['actif'] ?? false)) {
                        continue;
                    }
                    $row['total']++;
                    if (array_diff($compte['roles'] ?? [], $connus) !== [] || ($compte['roles'] ?? []) === []) {
                        $row['unknown']++;
                        $unknownTotal++;
                    }
                }

                $row['reachable'] = true;
                $row['version'] = (int) $matrice['version'];
                $rows[] = $row;

                continue;
            }

            try {
                $pdo = $this->connectToTenantDatabase($tenant);
                $stmt = $pdo->query('SELECT role, COUNT(*) AS n FROM users GROUP BY role');

                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $role = (string) $r['role'];
                    $count = (int) $r['n'];
                    $row['total'] += $count;
                    $row['roles'][$role] = $count;
                    $totals[$role] = ($totals[$role] ?? 0) + $count;
                }

                $row['reachable'] = true;
                $row['version'] = 1;
            } catch (\Exception $e) {
                // Base injoignable : la ligne reste marquée non joignable
            }

            $rows[] = $row;
        }

        // Rôles comptés chez un établissement d'avant la v2 sans figurer au
        // référentiel des autres : montrés tels quels plutôt que perdus.
        foreach (array_keys($totals) as $slug) {
            $referentiel[$slug] ??= ['slug' => $slug, 'name' => $slug, 'description' => null, 'level' => null, 'module' => null, 'statut' => 'inconnu'];
        }

        $ordre = array_values($referentiel);
        usort($ordre, fn ($a, $b) => [($a['level'] ?? 9), $a['name']] <=> [($b['level'] ?? 9), $b['name']]);

        return response()->json([
            'referentiel' => $ordre,
            'establishments' => $rows,
            'totals' => $totals,
            'unknown_total' => $unknownTotal,
            'generated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Statistiques consolidées de l'onglet Supervision (TECH) : état Docker
     * de chaque établissement, utilisateurs, réservations du jour (lues dans
     * la base de chaque tenant joignable) et alertes globales. Consommé en
     * AJAX par le dashboard — les inspections Docker sont locales et rapides,
     * les connexions PDO ont un timeout court (3s) et échouent en alerte
     * plutôt qu'en erreur.
     */
    public function supervisionStats(TenantProvisioningService $provisioner)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $establishments = [];
        $alerts = [];
        $usersTotal = 0;
        $bookingsToday = 0;
        $arrivalsToday = 0;
        $runningCount = 0;

        foreach (Tenant::orderBy('name')->get() as $tenant) {
            $health = $provisioner->health($tenant);

            $row = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'is_active' => (bool) $tenant->is_active,
                'app_status' => $health['app_status'],
                'db_status' => $health['db_status'],
                'web_status' => $health['web_status'] ?? null,
                'grc_status' => $health['grc_status'] ?? null,
                'has_website' => in_array('website', $tenant->modules ?? [], true),
                'has_grc' => in_array('grc', $tenant->modules ?? [], true),
                'app_port' => $tenant->app_port,
                'web_port' => $tenant->web_port ?? ($tenant->app_port ? $tenant->app_port + 1000 : null),
                'grc_port' => $tenant->grc_port ?? ($tenant->app_port ? $tenant->app_port + 2000 : null),
                'users_count' => (int) ($tenant->users_count ?? 0),
                'bookings_today' => null,
                'arrivals_today' => null,
                'url' => route('tech.establishments.show', $tenant),
                'provisioned' => (bool) $tenant->provisioned_at,
            ];

            $usersTotal += $row['users_count'];

            if ($health['healthy'] && $tenant->is_active) {
                $runningCount++;
            }

            // ── Alertes ──────────────────────────────────────────────────
            if (! $tenant->provisioned_at) {
                $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => 'Jamais provisionné — aucun container en place.'];
            } else {
                if ($tenant->docker_status === 'error') {
                    $alerts[] = ['level' => 'critical', 'tenant' => $tenant->name, 'message' => 'Dernier provisioning ou mise à jour en erreur.'];
                }
                if ($tenant->is_active && $health['app_status'] !== 'running') {
                    $alerts[] = ['level' => 'critical', 'tenant' => $tenant->name, 'message' => "Container applicatif « {$health['app_status']} » alors que l'établissement est actif."];
                }
                if ($tenant->is_active && $health['db_status'] !== 'running') {
                    $alerts[] = ['level' => 'critical', 'tenant' => $tenant->name, 'message' => "Base de données « {$health['db_status']} »."];
                }
                if ($row['has_website'] && $tenant->docker_web_container && ($health['web_status'] ?? 'absent') !== 'running') {
                    $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => "Site vitrine « {$health['web_status']} » — le site public est indisponible."];
                }
                if ($row['has_website'] && ! $tenant->docker_web_container) {
                    $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => 'Module Site web actif mais aucun container web provisionné — réappliquer les modules.'];
                }
                if ($row['has_grc'] && $tenant->docker_grc_container && ($health['grc_status'] ?? 'absent') !== 'running') {
                    $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => "Module GRC « {$health['grc_status']} » — la plateforme de contrôle de gestion est indisponible."];
                }
                if ($row['has_grc'] && ! $tenant->docker_grc_container) {
                    $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => 'Module GRC actif mais aucun container GRC provisionné — réappliquer les modules.'];
                }
            }

            // ── Réservations et utilisateurs (base du tenant, si joignable) ──────
            if ($tenant->provisioned_at && $health['db_status'] === 'running') {
                try {
                    $pdo = $this->connectToTenantDatabase($tenant);

                    $usersCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                    $usersTotal += ($usersCount - $row['users_count']);
                    $row['users_count'] = $usersCount;
                    if ($tenant->users_count !== $usersCount) {
                        $tenant->update(['users_count' => $usersCount]);
                    }

                    $row['bookings_today'] = (int) $pdo->query(
                        'SELECT COUNT(*) FROM bookings WHERE created_at::date = CURRENT_DATE'
                    )->fetchColumn();

                    $row['arrivals_today'] = (int) $pdo->query(
                        "SELECT COUNT(*) FROM bookings WHERE check_in = CURRENT_DATE AND status <> 'cancelled'"
                    )->fetchColumn();

                    $bookingsToday += $row['bookings_today'];
                    $arrivalsToday += $row['arrivals_today'];
                } catch (\Exception $e) {
                    $alerts[] = ['level' => 'warning', 'tenant' => $tenant->name, 'message' => 'Base injoignable pour la lecture des réservations et utilisateurs.'];
                }
            }

            $establishments[] = $row;
        }

        return response()->json([
            'counts' => [
                'establishments_total' => count($establishments),
                'establishments_running' => $runningCount,
                'users_total' => $usersTotal,
                'bookings_today' => $bookingsToday,
                'arrivals_today' => $arrivalsToday,
                'alerts' => count($alerts),
            ],
            'alerts' => $alerts,
            'establishments' => $establishments,
            'generated_at' => now()->format('H:i:s'),
        ]);
    }

    public function toggleUserActive(User $user)
    {
        $admin = Auth::user();
        if (! $admin || ! $admin->isTechAdmin()) {
            abort(403);
        }
        if ($user->id === $admin->id) {
            return back()->with('error', 'Auto-désactivation impossible.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        // S1 : Si désactivé, révoquer les sessions actives et le jeton de mémorisation
        if (! $user->is_active) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        }

        AuditLog::record(
            $admin->id,
            'user_management',
            sprintf(
                'Compte %s : utilisateur %s (%s)',
                $user->is_active ? 'réactivé' : 'désactivé',
                $user->name,
                $user->email
            ),
            'tech_admin',
            ['user_id' => $user->id, 'is_active' => $user->is_active]
        );

        return back()->with('success', 'Statut utilisateur modifié.');
    }

    public function forcePasswordReset(User $user)
    {
        $admin = Auth::user();
        if (! $admin || ! $admin->isTechAdmin()) {
            abort(403);
        }
        $tempPassword = Str::random(10);
        $user->forceFill([
            'password' => Hash::make($tempPassword),
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        // Le mot de passe lui-même ne part évidemment pas au journal : seul
        // le fait qu'un administrateur ait pris la main sur ce compte y figure.
        AuditLog::record(
            $admin->id,
            'user_management',
            "Mot de passe réinitialisé pour l'utilisateur {$user->name} ({$user->email})",
            'tech_admin',
            ['user_id' => $user->id]
        );

        return back()->with('success', "Mot de passe réinitialisé en : {$tempPassword}");
    }

    /**
     * Export CSV du rapport de supervision : une ligne par établissement
     * (identité, contacts, modules, infra) avec compteurs utilisateurs /
     * réservations lus en direct dans la base de chaque tenant joignable.
     * Format Excel-fr : UTF-8 BOM + délimiteur « ; » (cf. guide de l'onglet).
     */
    public function exportSupervision()
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $tenants = Tenant::with('owner')->orderBy('name')->get();

        $columns = [
            'Établissement', 'Slug', 'Actif', 'Statut Docker', 'Pays', 'Ville',
            'Devise', 'Adresse', 'Téléphone', 'Email', 'Propriétaire',
            'Email propriétaire', 'Modules actifs', 'Port applicatif',
            'Utilisateurs', 'Réservations', 'Provisionné le',
        ];

        $rows = [];
        foreach ($tenants as $tenant) {
            $users = $bookings = null;

            if ($tenant->provisioned_at) {
                try {
                    $pdo = $this->connectToTenantDatabase($tenant);
                    $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                    $bookings = (int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
                } catch (\Exception $e) {
                    // Base injoignable : compteurs N/D, la ligne reste exportée
                }
            }

            $rows[] = [
                $tenant->name,
                $tenant->slug,
                $tenant->is_active ? 'Oui' : 'Non',
                $tenant->docker_status,
                $tenant->settings['country'] ?? '',
                $tenant->settings['city'] ?? '',
                $tenant->currency,
                $tenant->address,
                $tenant->phone,
                $tenant->email,
                $tenant->owner?->name,
                $tenant->owner?->email,
                implode(', ', $tenant->modules ?? []),
                $tenant->app_port,
                $users ?? 'N/D',
                $bookings ?? 'N/D',
                $tenant->provisioned_at?->format('d/m/Y H:i') ?? 'Jamais',
            ];
        }

        AuditLog::record($user->id, 'export_supervision',
            "Export CSV du rapport de supervision ({$tenants->count()} établissement(s))", 'tech_admin');

        $filename = 'supervision_etablissements_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 : accents corrects sous Excel
            fputcsv($out, $columns, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── Import/Export > Backups des établissements ────────────────────────────

    /**
     * Liste des backups (onglet Import/Export), avec la planification de
     * chaque établissement. Consommé en AJAX.
     */
    public function backupsIndex(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $backupsQuery = TenantBackup::with('tenant')->latest();
        if ($request->filled('slug')) {
            $backupsQuery->whereHas('tenant', fn ($q) => $q->where('slug', $request->string('slug')));
        }

        $backups = $backupsQuery->limit(100)->get()->map(fn (TenantBackup $b) => [
            'id' => $b->id,
            'tenant' => $b->tenant?->name ?? '—',
            'slug' => $b->tenant?->slug,
            'filename' => $b->filename,
            'size' => $b->humanSize(),
            'status' => $b->status,
            'trigger' => $b->trigger,
            'error' => $b->error,
            'at' => $b->created_at?->format('d/m/Y H:i'),
            'ago' => $b->created_at?->diffForHumans(),
        ]);

        $schedules = BackupSchedule::with('tenant')->get()->keyBy('tenant_id')->map(fn ($s) => [
            'enabled' => $s->enabled,
            'frequency' => $s->frequency,
            'label' => $s->frequencyLabel(),
            'retention' => $s->retention,
            'next_run_at' => $s->next_run_at?->format('d/m/Y H:i'),
            'last_run_at' => $s->last_run_at?->format('d/m/Y H:i'),
        ]);

        return response()->json([
            'backups' => $backups,
            'schedules' => $schedules,
        ]);
    }

    /**
     * Sauvegarde manuelle immédiate d'un établissement.
     */
    public function backupCreate(Tenant $tenant, TenantBackupService $service)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $backup = $service->backup($tenant, 'manual');

        AuditLog::record($user->id, 'backup_create',
            "Sauvegarde manuelle de l'établissement {$tenant->name} ({$backup->status})", 'tech_admin',
            ['slug' => $tenant->slug, 'filename' => $backup->filename, 'status' => $backup->status]);

        if ($backup->status === 'failed') {
            return back()->with('error', "Échec de la sauvegarde de « {$tenant->name} » : {$backup->error}");
        }

        return back()->with('success', "Sauvegarde de « {$tenant->name} » créée ({$backup->humanSize()}) — fichier : {$service->displayPath($backup)}");
    }

    /**
     * Sauvegarde manuelle de tous les établissements provisionnés.
     */
    public function backupAll(TenantBackupService $service)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $tenants = Tenant::whereNotNull('provisioned_at')->get();
        $ok = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            $backup = $service->backup($tenant, 'manual');
            $backup->status === 'completed' ? $ok++ : $failed++;
        }

        AuditLog::record($user->id, 'backup_create',
            "Sauvegarde manuelle globale : {$ok} réussie(s), {$failed} échec(s)", 'tech_admin');

        $msg = "{$ok} sauvegarde(s) créée(s)".($failed ? ", {$failed} échec(s)" : '')." — dossier : {$service->displayDir()}";

        return $failed ? back()->with('warning', $msg) : back()->with('success', $msg);
    }

    /**
     * Restaure une sauvegarde existante dans la base de son établissement.
     * Les données actuelles sont intégralement remplacées par le contenu du
     * dump (--clean --if-exists). Volontairement limité au tenant d'origine
     * de la sauvegarde — pas de restauration croisée entre établissements.
     */
    public function backupRestore(TenantBackup $backup, TenantBackupService $service)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $tenant = $backup->tenant;
        if (! $tenant) {
            return back()->with('error', 'Établissement de cette sauvegarde introuvable.');
        }

        if ($backup->status !== 'completed') {
            return back()->with('error', 'Cette sauvegarde a échoué — rien à restaurer.');
        }

        [$ok, $error] = $service->restore($tenant, $backup->path);

        AuditLog::record($user->id, 'backup_restore',
            "Restauration de la sauvegarde {$backup->filename} dans l'établissement {$tenant->name} (".($ok ? 'réussie' : 'échec').')',
            'tech_admin', ['slug' => $tenant->slug, 'filename' => $backup->filename]);

        if (! $ok) {
            return back()->with('error', "Échec de la restauration sur « {$tenant->name} » : {$error}");
        }

        return back()->with('success', "Sauvegarde « {$backup->filename} » restaurée dans « {$tenant->name} » — les données de l'application ont été remplacées par celles du {$backup->created_at->format('d/m/Y à H:i')}.");
    }

    /**
     * Importe un fichier de sauvegarde (.sql.gz ou .sql) depuis le PC et le
     * restaure dans l'établissement sélectionné. Le fichier est d'abord
     * archivé dans le dossier backups (trigger « imported ») puis rejoué.
     */
    public function backupImport(Request $request, Tenant $tenant, TenantBackupService $service)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $request->validate([
            'backup_file' => ['required', 'file', 'max:512000'], // 500 Mo
        ]);

        $file = $request->file('backup_file');
        $original = strtolower($file->getClientOriginalName());

        if (! str_ends_with($original, '.sql.gz') && ! str_ends_with($original, '.sql')) {
            return back()->with('error', 'Format non pris en charge — importez un fichier .sql.gz (généré par cet outil) ou .sql.');
        }

        $ext = str_ends_with($original, '.sql.gz') ? 'sql.gz' : 'sql';
        $filename = sprintf('%s_imported_%s.%s', $tenant->slug, now()->format('Ymd_His'), $ext);
        $relPath = TenantBackupService::DIR.'/'.$filename;

        Storage::disk('local')->putFileAs(
            TenantBackupService::DIR, $file, $filename
        );

        $backup = TenantBackup::create([
            'tenant_id' => $tenant->id,
            'filename' => $filename,
            'path' => $relPath,
            'size_bytes' => (int) Storage::disk('local')->size($relPath),
            'status' => 'completed',
            'trigger' => 'imported',
        ]);

        [$ok, $error] = $service->restore($tenant, $relPath);

        AuditLog::record($user->id, 'backup_import',
            "Import du fichier {$original} et restauration dans {$tenant->name} (".($ok ? 'réussie' : 'échec').')',
            'tech_admin', ['slug' => $tenant->slug, 'filename' => $filename]);

        if (! $ok) {
            return back()->with('error', "Fichier importé et archivé, mais échec de la restauration sur « {$tenant->name} » : {$error}");
        }

        return back()->with('success', "Fichier « {$original} » importé et restauré dans « {$tenant->name} » — archive conservée : {$service->displayPath($backup)}");
    }

    public function backupDownload(TenantBackup $backup)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        if ($backup->status !== 'completed' || ! Storage::disk('local')->exists($backup->path)) {
            abort(404, 'Fichier de sauvegarde introuvable.');
        }

        AuditLog::record($user->id, 'backup_download',
            "Téléchargement du backup {$backup->filename}", 'tech_admin', ['slug' => $backup->tenant?->slug]);

        return Storage::disk('local')->download($backup->path, $backup->filename);
    }

    public function backupDelete(TenantBackup $backup, TenantBackupService $service)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $name = $backup->filename;
        $service->delete($backup);

        AuditLog::record($user->id, 'backup_delete', "Suppression du backup {$name}", 'tech_admin');

        return back()->with('success', "Sauvegarde « {$name} » supprimée.");
    }

    /**
     * Crée ou met à jour la planification cron de backup d'un établissement.
     */
    public function backupSchedule(Request $request, Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isTechAdmin()) {
            abort(403);
        }

        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'frequency' => ['required', Rule::in(['daily', 'weekly', 'monthly'])],
            'hour' => ['required', 'integer', 'between:0,23'],
            'minute' => ['required', 'integer', 'between:0,59'],
            'day_of_week' => ['nullable', 'integer', 'between:0,6'],
            'day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'retention' => ['required', 'integer', 'between:1,365'],
        ]);

        $schedule = BackupSchedule::firstOrNew(['tenant_id' => $tenant->id]);
        $schedule->fill([
            'enabled' => $request->boolean('enabled'),
            'frequency' => $validated['frequency'],
            'hour' => $validated['hour'],
            'minute' => $validated['minute'],
            'day_of_week' => $validated['frequency'] === 'weekly' ? ($validated['day_of_week'] ?? 1) : null,
            'day_of_month' => $validated['frequency'] === 'monthly' ? ($validated['day_of_month'] ?? 1) : null,
            'retention' => $validated['retention'],
        ]);
        $schedule->next_run_at = $schedule->enabled ? $schedule->computeNextRun() : null;
        $schedule->save();

        AuditLog::record($user->id, 'backup_schedule',
            'Planification de backup '.($schedule->enabled ? 'activée' : 'désactivée')." pour {$tenant->name} ({$schedule->frequencyLabel()})",
            'tech_admin', ['slug' => $tenant->slug]);

        return back()->with('success', "Planification de sauvegarde enregistrée pour « {$tenant->name} ».");
    }

    // Espace BUSINESS
    public function businessDashboard(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        $segment = $request->segment(2); // business/{segment}
        $activeTab = $request->input('tab', $segment ?: 'dashboard');

        if (! in_array($activeTab, ['dashboard', 'establishments', 'analytics', 'clients', 'employees', 'revenue', 'control'])) {
            $activeTab = 'dashboard';
        }

        // Charger uniquement les établissements appartenant à ce propriétaire
        $tenants = $user->tenants()->orderBy('name')->get();

        if (in_array($activeTab, ['tenants', 'establishments', 'dashboard'], true)) {
            app(TenantDatabase::class)->syncUsersCountForTenants($tenants);
        }

        return view('admin.dashboard', compact('activeTab', 'tenants'));
    }

    /**
     * Fiche d'un établissement côté business (propriétaire) : rubriques
     * génériques (informations, utilisateurs, vue financière). Le propriétaire
     * ne voit que ses propres établissements.
     */
    public function businessShowTenant(Request $request, Tenant $tenant)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }
        if ($tenant->owner_id !== $user->id) {
            abort(403, 'Cet établissement ne vous appartient pas.');
        }

        $section = $request->query('section', 'finance');
        if (! in_array($section, ['finance', 'info', 'users'], true)) {
            $section = 'finance';
        }

        $tenantUsers = collect();
        try {
            $tenantDb = app(TenantDatabase::class);
            if ($section === 'users') {
                // Avec leurs affectations : la colonne héritée users.role peut
                // être périmée.
                $tenantUsers = collect($tenantDb->users($tenant));

                if ($tenant->users_count !== $tenantUsers->count()) {
                    $tenant->update(['users_count' => $tenantUsers->count()]);
                    $tenant->users_count = $tenantUsers->count();
                }
            } else {
                $tenantDb->syncUsersCount($tenant);
            }
        } catch (\Exception $e) {
            if ($section === 'users') {
                session()->now('error', "Impossible de se connecter à l'établissement : ".$e->getMessage());
            }
        }

        return view('admin.business.establishment', compact('tenant', 'tenantUsers', 'section'));
    }

    /**
     * Données financières d'UN établissement du propriétaire (AJAX) : résumé
     * + série de revenus, via l'API reporting du tenant.
     */
    public function businessEstablishmentFinance(Request $request, Tenant $tenant, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }
        if ($tenant->owner_id !== $user->id) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $query = array_filter(['period' => $period, 'from' => $from, 'to' => $to], fn ($v) => $v !== null && $v !== '');

        $summary = $client->fetch($tenant, 'summary', $query);
        if ($summary === null) {
            return response()->json(['reachable' => false]);
        }

        $revenue = $client->fetch($tenant, 'revenue', $query);
        $alerts = $client->fetch($tenant, 'alerts', $query);
        $finance = $client->fetch($tenant, 'finance', $query);
        $control = $client->fetch($tenant, 'control', $query);

        return response()->json([
            'reachable' => true,
            'period' => $period,
            'summary' => $summary,
            'series' => $revenue['series'] ?? null,
            'alerts' => $alerts['alerts'] ?? [],
            'finance' => $finance,
            'control' => $control,
        ]);
    }

    /**
     * Vue d'ensemble 360° (AJAX) : données financières consolidées des
     * établissements du propriétaire, via l'API reporting de chaque tenant.
     */
    public function businessOverviewData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);

        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();

        return response()->json($client->overview($tenants, $period, $from, $to));
    }

    /**
     * Rapport financier consolidé (AJAX) : encaissements, dépenses, audit de
     * caisse, factures et résultat net de tous les établissements du
     * propriétaire. Page « Rapport ».
     */
    public function businessReportData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();

        return response()->json($client->financeReport($tenants, $period, $from, $to));
    }

    /** Contrôle d'exploitation consolidé (AJAX) : anomalies détaillées & audit. */
    public function businessControlData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $query = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name');
        if ($request->filled('slug')) {
            $query->where('slug', $request->string('slug'));
        }
        $tenants = $query->get();

        return response()->json($client->control($tenants, $period, $from, $to));
    }

    /** Export Excel (avec graphes) du rapport financier consolidé. */
    public function businessReportExcel(Request $request, BusinessReportingClient $client, BusinessReportExporter $exporter)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();
        $report = $client->financeReport($tenants, $period, $from, $to);

        AuditLog::record($user->id, 'business_report_export', "Export Excel du rapport financier ({$period})", 'business');

        $spreadsheet = $exporter->excel($report);
        $filename = 'rapport_financier_'.$period.'_'.now()->format('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->setIncludeCharts(true);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Export PDF du rapport financier consolidé. */
    public function businessReportPdf(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();
        $report = $client->financeReport($tenants, $period, $from, $to);

        AuditLog::record($user->id, 'business_report_export', "Export PDF du rapport financier ({$period})", 'business');

        $pdf = Pdf::loadView('admin.business.report-pdf', [
            'report' => $report,
            'ownerName' => $user->name,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('rapport_financier_'.$period.'_'.now()->format('Ymd_His').'.pdf');
    }

    /**
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function businessPeriodParams(Request $request): array
    {
        $p = (string) $request->query('period', 'month');
        $period = in_array($p, ['today', 'week', 'month', 'year', 'custom'], true) ? $p : 'month';
        $from = $request->query('from');
        $to = $request->query('to');

        return [
            $period,
            is_string($from) && $from !== '' ? $from : null,
            is_string($to) && $to !== '' ? $to : null,
        ];
    }

    /**
     * Employés (AJAX) : liste consolidée du personnel de tous les
     * établissements du propriétaire (nom, email, téléphone, poste, date de
     * création), avec filtre par établissement. Lu directement dans la base
     * de chaque établissement.
     */
    public function businessEmployeesData(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        $query = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name');
        if ($request->filled('slug')) {
            $query->where('slug', $request->string('slug'));
        }
        $tenants = $query->get();

        $employees = [];
        $unreachable = [];

        foreach ($tenants as $tenant) {
            try {
                // TenantDatabase lit le rôle principal quelle que soit la
                // version de l'établissement (colonne ou affectations).
                $rows = array_map(static fn ($u): array => (array) $u, app(TenantDatabase::class)->users($tenant));

                foreach ($rows as $r) {
                    $employees[] = [
                        'name' => $r['name'],
                        'email' => $r['email'],
                        'phone' => $r['phone'] ?: '—',
                        'role' => $r['role'],
                        'is_active' => (bool) $r['is_active'],
                        'establishment' => $tenant->name,
                        'slug' => $tenant->slug,
                        'created_at' => ($r['created_at'] ?? null) ? Carbon::parse($r['created_at'])->format('d/m/Y') : '—',
                        'created_ts' => ($r['created_at'] ?? null) ? Carbon::parse($r['created_at'])->timestamp : 0,
                    ];
                }
            } catch (\Exception $e) {
                $unreachable[] = $tenant->name;
            }
        }

        // Tri global : plus récents d'abord
        usort($employees, fn ($a, $b) => $b['created_ts'] <=> $a['created_ts']);

        return response()->json([
            'employees' => $employees,
            'total' => count($employees),
            'unreachable' => $unreachable,
            'generated_at' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Statistiques comparatives (AJAX) : performance et évolution comparées
     * des établissements du propriétaire. Page « Statistiques ».
     */
    public function businessStatsData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);

        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();

        return response()->json($client->statistics($tenants, $period, $from, $to));
    }

    /**
     * Analytique de la clientèle consolidée (page « Clients ») : meilleurs
     * clients, rentabilité, segmentation RFM et marchés émetteurs.
     */
    public function businessClientsData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);

        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();

        return response()->json($client->customers($tenants, $period, $from, $to));
    }

    /**
     * Séries de revenus consolidées (graphe d'évolution) : additionne les
     * séries de chaque établissement point par point.
     */
    public function businessRevenueData(Request $request, BusinessReportingClient $client)
    {
        $user = Auth::user();
        if (! $user || ! $user->isOwner()) {
            abort(403);
        }

        [$period, $from, $to] = $this->businessPeriodParams($request);
        $query = array_filter(['period' => $period, 'from' => $from, 'to' => $to], fn ($v) => $v !== null && $v !== '');

        $tenants = $user->tenants()->whereNotNull('provisioned_at')->orderBy('name')->get();

        $labels = [];
        $hotel = [];
        $restaurant = [];
        $shop = [];
        $banquet = [];

        foreach ($tenants as $tenant) {
            $data = $client->fetch($tenant, 'revenue', $query);
            $series = $data['series'] ?? null;
            if (! $series) {
                continue;
            }

            if (empty($labels)) {
                $labels = $series['labels'] ?? [];
                $hotel = $series['hotel'] ?? [];
                $restaurant = $series['restaurant'] ?? [];
                $shop = $series['shop'] ?? [];
                $banquet = $series['banquet'] ?? [];
            } else {
                foreach (($series['hotel'] ?? []) as $i => $v) {
                    $hotel[$i] = ($hotel[$i] ?? 0) + $v;
                }
                foreach (($series['restaurant'] ?? []) as $i => $v) {
                    $restaurant[$i] = ($restaurant[$i] ?? 0) + $v;
                }
                foreach (($series['shop'] ?? []) as $i => $v) {
                    $shop[$i] = ($shop[$i] ?? 0) + $v;
                }
                foreach (($series['banquet'] ?? []) as $i => $v) {
                    $banquet[$i] = ($banquet[$i] ?? 0) + $v;
                }
            }
        }

        return response()->json([
            'period' => $period,
            'labels' => $labels,
            'hotel' => array_values($hotel),
            'restaurant' => array_values($restaurant),
            'shop' => array_values($shop),
            'banquet' => array_values($banquet),
        ]);
    }
}
