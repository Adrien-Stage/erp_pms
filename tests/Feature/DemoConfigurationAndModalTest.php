<?php

use App\Models\DemoGenerationRun;
use App\Models\User;
use Demo\Config\DemoConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('validation de capacité autorise 0 par catégorie mais exige au moins 1 chambre et cohérence restaurant', function () {
    // 0 suite présidentielle autorisé, total >= 1 valide
    $valide = DemoConfiguration::validate([
        'profile' => 'custom',
        'rooms_standard' => 5,
        'rooms_comfort' => 0,
        'rooms_junior_suite' => 0,
        'rooms_presidential_suite' => 0,
        'restaurants_count' => 1,
        'banquet_halls_count' => 0,
        'bars_count' => 1,
        'kitchens_count' => 1,
        'event_halls_count' => 0,
        'shops_count' => 0,
    ], ['hotel', 'restaurant', 'shop']);

    expect($valide['rooms_standard'])->toBe(5)
        ->and($valide['rooms_comfort'])->toBe(0);

    // 0 chambre au total -> rejeté
    expect(fn () => DemoConfiguration::validate([
        'rooms_standard' => 0,
        'rooms_comfort' => 0,
        'rooms_junior_suite' => 0,
        'rooms_presidential_suite' => 0,
    ], ['hotel', 'restaurant']))->toThrow(ValidationException::class);

    // 0 restaurant avec bar > 0 -> rejeté
    expect(fn () => DemoConfiguration::validate([
        'rooms_standard' => 4,
        'restaurants_count' => 0,
        'bars_count' => 1,
        'kitchens_count' => 0,
        'banquet_halls_count' => 0,
    ], ['hotel', 'restaurant']))->toThrow(ValidationException::class);

    // Module restaurant désactivé avec restaurants_count > 0 -> rejeté
    expect(fn () => DemoConfiguration::validate([
        'rooms_standard' => 4,
        'restaurants_count' => 1,
        'bars_count' => 1,
        'kitchens_count' => 1,
        'banquet_halls_count' => 0,
    ], ['hotel', 'shop']))->toThrow(ValidationException::class);
});

test('les profils petit et grand hôtel produisent des estimations proportionnelles à la capacité', function () {
    $profiles = DemoConfiguration::profiles();
    $modules = ['hotel', 'restaurant', 'shop', 'housekeeping', 'technique', 'rh', 'ledger'];

    $small = DemoConfiguration::estimateVolume(
        DemoConfiguration::validate($profiles[DemoConfiguration::PROFILE_SMALL], $modules),
        $modules,
    );
    $large = DemoConfiguration::estimateVolume(
        DemoConfiguration::validate($profiles[DemoConfiguration::PROFILE_LARGE], $modules),
        $modules,
    );

    expect($small['total_rooms'])->toBe(12)
        ->and($large['total_rooms'])->toBe(60)
        ->and($large['available_room_nights'])->toBeGreaterThan($small['available_room_nights'])
        ->and($large['bookings'])->toBeGreaterThan($small['bookings'])
        ->and($large['total_records'])->toBeGreaterThan($small['total_records']);
});

test('les endpoints de modale estiment, sauvegardent la configuration et créent un suivi de génération', function () {
    Queue::fake();

    $admin = User::factory()->create([
        'role' => User::ROLE_TECH_ADMIN,
        'is_active' => true,
    ]);

    $tenant = etablissementValide([
        'name' => 'Hôtel Zingana Demo',
        'slug' => 'zingana-demo-modal',
        'currency' => 'XAF',
        'is_active' => true,
        'docker_status' => 'running',
        'modules' => ['hotel', 'restaurant', 'shop', 'housekeeping', 'ledger'],
    ]);

    $this->actingAs($admin);

    // 1. Estimation valide via POST JSON
    $payload = [
        'profile' => 'custom',
        'rooms_standard' => 8,
        'rooms_comfort' => 6,
        'rooms_junior_suite' => 2,
        'rooms_presidential_suite' => 1,
        'restaurants_count' => 1,
        'banquet_halls_count' => 1,
        'bars_count' => 1,
        'kitchens_count' => 1,
        'event_halls_count' => 1,
        'shops_count' => 1,
        'seed' => 98765,
        'start_date' => now()->startOfYear()->toDateString(),
        'target_occupancy' => 70,
        'standing' => 'premium',
        'edge_cases' => 'realistic',
    ];

    $this->postJson(route('tech.establishments.demo-data.estimate', $tenant), $payload)
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('estimate.total_rooms', 17);

    // 2. Sauvegarde persistée sur le tenant
    $this->postJson(route('tech.establishments.demo-data.config', $tenant), $payload)
        ->assertOk()
        ->assertJsonPath('saved', true);

    $tenant->refresh();
    expect($tenant->settings['demo_config']['rooms_comfort'])->toBe(6)
        ->and($tenant->settings['demo_config']['seed'])->toBe(98765);

    // 3. Lancement crée une entrée DemoGenerationRun + route de polling
    $launch = $this->postJson(route('tech.establishments.demo-data', $tenant), $payload)
        ->assertStatus(202)
        ->assertJsonStructure(['run_id', 'status', 'status_url']);

    $runId = $launch->json('run_id');
    expect($runId)->not->toBeNull();
    expect(DemoGenerationRun::find($runId)?->tenant_id)->toBe($tenant->id);

    $this->getJson(route('tech.establishments.demo-data.status', [$tenant, $runId]))
        ->assertOk()
        ->assertJsonPath('action', DemoGenerationRun::ACTION_INSTALL);
});

test('la fiche établissement TECH affiche la modale de configuration démo', function () {
    $admin = User::factory()->create([
        'role' => User::ROLE_TECH_ADMIN,
        'is_active' => true,
    ]);

    $tenant = etablissementValide([
        'name' => 'Zingana Vue',
        'slug' => 'zingana-vue-modal',
        'currency' => 'XAF',
        'is_active' => true,
        'modules' => ['hotel', 'restaurant', 'shop'],
    ]);

    $this->actingAs($admin)
        ->get(route('tech.establishments.show', ['tenant' => $tenant, 'section' => 'settings']))
        ->assertOk()
        ->assertSee('demoConfigModal', false)
        ->assertSee('rooms_comfort', false)
        ->assertSee('Confort', false)
        ->assertSee('Salles de fêtes', false);
});
