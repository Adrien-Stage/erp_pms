<?php

use App\Models\Tenant;
use App\Services\DemoDataService;
use App\Services\DemoWebsiteSyncService;
use App\Services\EtablissementApi;
use App\Services\TenantDatabase;
use App\Services\TenantSecrets;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\DemoTenantSchema;

uses(RefreshDatabase::class);

function makeTenantDbStub(PDO $pdo): TenantDatabase
{
    return new class($pdo) extends TenantDatabase
    {
        public function __construct(private readonly PDO $pdo) {}

        public function connect(Tenant $tenant): PDO
        {
            return $this->pdo;
        }

        public function syncUsersCount(Tenant $tenant): int
        {
            return 0;
        }
    };
}

function makeServiceWithPdo(PDO $pdo, ?EtablissementApi $api = null): DemoDataService
{
    return new DemoDataService(
        makeTenantDbStub($pdo),
        $api,
        app(DemoWebsiteSyncService::class),
    );
}

test('un petit hôtel et un grand hôtel produisent des volumes et capacités proportionnels sans chevauchement', function () {
    $pdoSmall = DemoTenantSchema::boot();
    $pdoLarge = DemoTenantSchema::boot();

    $modules = ['hotel', 'restaurant', 'shop', 'housekeeping', 'technique', 'rh'];
    $smallTenant = etablissementValide([
        'name' => 'Auberge Test', 'slug' => 'auberge-test', 'currency' => 'XAF', 'is_active' => true, 'modules' => $modules,
    ]);
    $largeTenant = etablissementValide([
        'name' => 'Grand Palace Test', 'slug' => 'grand-palace-test', 'currency' => 'XAF', 'is_active' => true, 'modules' => $modules,
    ]);

    $start = now()->subMonths(2)->startOfMonth()->toDateString();

    makeServiceWithPdo($pdoSmall)->install($smallTenant, fn () => null, [
        'profile' => 'small',
        'rooms_standard' => 6, 'rooms_comfort' => 4, 'rooms_junior_suite' => 2, 'rooms_presidential_suite' => 0,
        'restaurants_count' => 1, 'banquet_halls_count' => 1, 'bars_count' => 1, 'kitchens_count' => 1,
        'event_halls_count' => 0, 'shops_count' => 1,
        'seed' => 12345, 'start_date' => $start, 'target_occupancy' => 45, 'standing' => 'economic', 'edge_cases' => 'minimal',
    ]);

    makeServiceWithPdo($pdoLarge)->install($largeTenant, fn () => null, [
        'profile' => 'large',
        'rooms_standard' => 20, 'rooms_comfort' => 14, 'rooms_junior_suite' => 6, 'rooms_presidential_suite' => 2,
        'restaurants_count' => 2, 'banquet_halls_count' => 2, 'bars_count' => 2, 'kitchens_count' => 2,
        'event_halls_count' => 2, 'shops_count' => 1,
        'seed' => 12345, 'start_date' => $start, 'target_occupancy' => 80, 'standing' => 'premium', 'edge_cases' => 'realistic',
    ]);

    $smallRooms = (int) $pdoSmall->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
    $largeRooms = (int) $pdoLarge->query('SELECT COUNT(*) FROM rooms')->fetchColumn();
    $smallPres = (int) $pdoSmall->query("SELECT COUNT(*) FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE rt.code = 'SPRES'")->fetchColumn();
    $largePres = (int) $pdoLarge->query("SELECT COUNT(*) FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE rt.code = 'SPRES'")->fetchColumn();

    $smallBookings = (int) $pdoSmall->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
    $largeBookings = (int) $pdoLarge->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
    $smallRestos = (int) $pdoSmall->query("SELECT COUNT(*) FROM points_of_sale WHERE kind = 'restauration'")->fetchColumn();
    $largeRestos = (int) $pdoLarge->query("SELECT COUNT(*) FROM points_of_sale WHERE kind = 'restauration'")->fetchColumn();
    $largeEvents = (int) $pdoLarge->query('SELECT COUNT(*) FROM spaces WHERE point_of_sale_id IS NULL')->fetchColumn();

    expect($smallRooms)->toBe(12)
        ->and($largeRooms)->toBe(42)
        ->and($smallPres)->toBe(0)
        ->and($largePres)->toBe(2)
        ->and($smallRestos)->toBe(1)
        ->and($largeRestos)->toBe(2)
        ->and($largeEvents)->toBe(2)
        ->and($largeBookings)->toBeGreaterThan($smallBookings);

    // Vérification stricte : aucun chevauchement de réservations actives sur la même chambre et les mêmes nuitées
    $overlaps = $pdoLarge->query("
        SELECT COUNT(*) FROM bookings a
        JOIN bookings b ON a.room_id = b.room_id AND a.id < b.id
        WHERE a.status IN ('pending','confirmed','checked_in','checked_out','completed')
          AND b.status IN ('pending','confirmed','checked_in','checked_out','completed')
          AND a.check_in < b.check_out AND b.check_in < a.check_out
    ")->fetchColumn();
    expect((int) $overlaps)->toBe(0);

    // Cohérence capacité : nuitées vendues <= chambres * jours
    $daysCount = max(1, (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::today()) + 20);
    $soldNights = (int) $pdoLarge->query("SELECT COALESCE(SUM(total_nights), 0) FROM bookings WHERE status IN ('confirmed','checked_in','completed')")->fetchColumn();
    expect($soldNights)->toBeLessThanOrEqual($largeRooms * $daysCount);
});

test('les modules désactivés reçoivent zéro enregistrement et le jeu est reproductible avec la même graine', function () {
    $pdoHotelOnly = DemoTenantSchema::boot();
    $tenant = etablissementValide([
        'name' => 'Hôtel Minimal', 'slug' => 'hotel-minimal', 'currency' => 'XAF', 'is_active' => true, 'modules' => ['hotel'],
    ]);

    makeServiceWithPdo($pdoHotelOnly)->install($tenant, fn () => null, [
        'profile' => 'custom',
        'rooms_standard' => 5, 'rooms_comfort' => 3, 'rooms_junior_suite' => 0, 'rooms_presidential_suite' => 0,
        'restaurants_count' => 0, 'banquet_halls_count' => 0, 'bars_count' => 0, 'kitchens_count' => 0,
        'event_halls_count' => 0, 'shops_count' => 0,
        'seed' => 7777, 'start_date' => now()->subMonth()->toDateString(), 'target_occupancy' => 55, 'standing' => 'standard', 'edge_cases' => 'minimal',
    ]);

    expect((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM rooms')->fetchColumn())->toBe(8)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM bookings')->fetchColumn())->toBeGreaterThan(5)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM restaurant_menu_items')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM restaurant_customer_orders')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM shop_products')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM shop_orders')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM housekeeping_teams')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM housekeeping_assignments')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM minibar_articles')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM maintenance_requests')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM hr_employees')->fetchColumn())->toBe(0)
        ->and((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM discussion_conversations')->fetchColumn())->toBe(0);

    $tenant->refresh();
    expect($tenant->site_content)->toBeNull();

    // Reproductibilité exacte avec la même graine
    $pdoClone = DemoTenantSchema::boot();
    $tenantClone = etablissementValide([
        'name' => 'Hôtel Clone', 'slug' => 'hotel-clone', 'currency' => 'XAF', 'is_active' => true, 'modules' => ['hotel'],
    ]);
    makeServiceWithPdo($pdoClone)->install($tenantClone, fn () => null, [
        'profile' => 'custom',
        'rooms_standard' => 5, 'rooms_comfort' => 3, 'rooms_junior_suite' => 0, 'rooms_presidential_suite' => 0,
        'restaurants_count' => 0, 'banquet_halls_count' => 0, 'bars_count' => 0, 'kitchens_count' => 0,
        'event_halls_count' => 0, 'shops_count' => 0,
        'seed' => 7777, 'start_date' => now()->subMonth()->toDateString(), 'target_occupancy' => 55, 'standing' => 'standard', 'edge_cases' => 'minimal',
    ]);

    expect((int) $pdoClone->query('SELECT COUNT(*) FROM bookings')->fetchColumn())
        ->toBe((int) $pdoHotelOnly->query('SELECT COUNT(*) FROM bookings')->fetchColumn())
        ->and((int) $pdoClone->query('SELECT SUM(total_amount) FROM bookings')->fetchColumn())
        ->toBe((int) $pdoHotelOnly->query('SELECT SUM(total_amount) FROM bookings')->fetchColumn());
});

test('installation complète couvre tous les modules, alimente le site web et la purge laisse intactes les données réelles', function () {
    Storage::fake('public');
    Http::fake([
        '*/api/demo/assets' => Http::response(['ok' => true, 'path' => 'demo/hero.jpg'], 200),
        '*/api/demo/finalize' => Http::response([
            'ok' => true,
            'created' => ['invoices' => [], 'journal_entries' => [], 'night_audits' => []],
            'stats' => ['invoices' => 12, 'journal_entries' => 28, 'night_audits' => 15],
        ], 200),
        '*/api/demo/purge' => Http::response(['ok' => true], 200),
    ]);

    $pdo = DemoTenantSchema::boot();

    // Données RÉELLES préexistantes qui ne doivent JAMAIS être effacées par la purge démo
    $pdo->exec("INSERT INTO room_types (code, name, base_capacity, max_capacity, base_price) VALUES ('REAL', 'Suite Réelle', 2, 2, 9500000)");
    $realRtId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO rooms (room_type_id, number, floor, status) VALUES ({$realRtId}, '999', '9', 'available')");
    $realRoomId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO customers (first_name, last_name, email, notes) VALUES ('Client', 'Réel', 'client.reel@hotel.cm', 'Client VIP réel')");
    $realCustId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO bookings (room_id, customer_id, booking_number, status, check_in, check_out, total_nights, price_per_night, total_room_amount, total_amount) VALUES ({$realRoomId}, {$realCustId}, 'REAL-0001', 'confirmed', '2026-12-28', '2026-12-30', 2, 9500000, 19000000, 19000000)");

    $allModules = ['hotel', 'restaurant', 'shop', 'housekeeping', 'technique', 'rh', 'discussions', 'analytics', 'ledger', 'website'];
    $tenant = etablissementValide([
        'name' => 'Zingana Complet', 'slug' => 'zingana-complet', 'currency' => 'XAF',
        'is_active' => true, 'modules' => $allModules, 'provisioned_at' => now(),
    ]);

    $apiStub = new class(app(TenantSecrets::class)) extends EtablissementApi
    {
        public function disponible(Tenant $tenant): bool
        {
            return true;
        }

        public function requete(Tenant $tenant, string $methode, string $chemin, array $donnees = [], int $delai = 8): ?Response
        {
            return Http::withToken('fake')->post('http://tenant-test'.$chemin, $donnees);
        }
    };

    $svc = makeServiceWithPdo($pdo, $apiStub);
    $svc->install($tenant, fn () => null, [
        'profile' => 'medium',
        'rooms_standard' => 8, 'rooms_comfort' => 6, 'rooms_junior_suite' => 2, 'rooms_presidential_suite' => 1,
        'restaurants_count' => 1, 'banquet_halls_count' => 1, 'bars_count' => 1, 'kitchens_count' => 1,
        'event_halls_count' => 1, 'shops_count' => 1,
        'seed' => 202699, 'start_date' => now()->subMonths(2)->startOfMonth()->toDateString(),
        'target_occupancy' => 70, 'standing' => 'standard', 'edge_cases' => 'realistic',
    ]);

    // Vérifie que chaque grand domaine contient des données
    foreach ([
        'users', 'shift_weeks', 'shift_assignments', 'hr_employees', 'hr_contracts',
        'customers', 'partner_organizations', 'wallets', 'rooms', 'room_images', 'room_rates',
        'room_cost_sheets', 'bookings', 'folio_items', 'payments', 'loyalty_transactions',
        'reception_sales', 'suppliers', 'stock_items', 'purchase_requests', 'purchase_orders',
        'goods_receipts', 'stock_lots', 'supplier_invoices', 'stock_requisitions',
        'stock_transfers', 'external_issues', 'stock_counts', 'points_of_sale',
        'restaurant_menu_items', 'restaurant_customer_orders', 'restaurant_buffet_services',
        'restaurant_banquets', 'restaurant_waste_logs', 'stock_cuts', 'shop_products',
        'shop_orders', 'housekeeping_teams', 'housekeeping_assignments', 'minibar_checks',
        'maintenance_requests', 'cash_register_sessions', 'cash_register_disbursements',
        'shift_handovers', 'expenses', 'budget_lines', 'forecast_lines',
        'discussion_conversations', 'audit_logs', 'recovery_cases',
    ] as $tbl) {
        expect((int) $pdo->query("SELECT COUNT(*) FROM \"{$tbl}\"")->fetchColumn())
            ->toBeGreaterThan(0, "La table {$tbl} devrait contenir au moins 1 ligne démo.");
    }

    // Contraintes de longueur PostgreSQL (country / nationality varchar(5))
    $badCountries = (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE length(country) > 5 OR length(nationality) > 5')->fetchColumn();
    expect($badCountries)->toBe(0);

    // Site web & images synchronisés
    $tenant->refresh();
    expect($tenant->site_content['pages']['home']['hero']['title'])->toBe('Zingana Complet');
    Storage::disk('public')->assertExists('demo/zingana-complet/hero.jpg');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/api/demo/finalize'));

    // Purge complète : retire tout le démo et laisse les données réelles intactes !
    $svc->purge($tenant, fn () => null);
    $tenant->refresh();

    expect((int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_number LIKE 'DEMO-%'")->fetchColumn())->toBe(0)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn())->toBe(1)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM rooms')->fetchColumn())->toBe(1)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn())->toBe(1)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM restaurant_customer_orders')->fetchColumn())->toBe(0)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM shop_orders')->fetchColumn())->toBe(0)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM hr_employees')->fetchColumn())->toBe(0)
        ->and((int) $pdo->query('SELECT COUNT(*) FROM recovery_cases')->fetchColumn())->toBe(0)
        ->and($tenant->site_content)->toBeNull();

    Storage::disk('public')->assertMissing('demo/zingana-complet/hero.jpg');
});
