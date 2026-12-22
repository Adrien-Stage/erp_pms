<?php

/**
 * Contrôle d'intégrité structurelle et monétaire du jeu de démonstration officiel
 * dans demo/ : cohérence du manifest v3, des fichiers JSON et des seeders modulaires.
 */
test('le manifest v3 du jeu de démonstration référence les seeders modulaires valides dans l ordre attendu', function () {
    $manifestPath = base_path('demo/manifest.json');
    expect(file_exists($manifestPath))->toBeTrue();

    $manifest = json_decode(file_get_contents($manifestPath), true);
    expect($manifest)->toBeArray()
        ->and($manifest['version'])->toBe(3)
        ->and($manifest['steps'])->toBeArray()->not->toBeEmpty();

    $attendus = [
        'StaffSeeder',
        'HrSeeder',
        'CustomerSeeder',
        'HotelSeeder',
        'ProcurementStockSeeder',
        'BookingSeeder',
        'RestaurantSeeder',
        'ShopSeeder',
        'HousekeepingSeeder',
        'TechniqueSeeder',
        'CashAndFinanceSeeder',
        'DiscussionsAuditRecoverySeeder',
    ];

    $recus = array_column($manifest['steps'], 'seeder');
    expect($recus)->toBe($attendus);

    foreach ($recus as $seeder) {
        $fichier = base_path("demo/Seeders/{$seeder}.php");
        expect(file_exists($fichier))->toBeTrue();
        expect(class_exists("Demo\\Seeders\\{$seeder}"))->toBeTrue();
    }
});

test('tous les fichiers JSON de demo/data sont valides et couvrent le contrat métier', function () {
    $fichiers = ['people', 'hotel', 'restaurant', 'shop', 'operations', 'staff'];
    $donnees = [];

    foreach ($fichiers as $nom) {
        $chemin = base_path("demo/data/{$nom}.json");
        expect(file_exists($chemin))->toBeTrue();

        $decode = json_decode(file_get_contents($chemin), true);
        expect(json_last_error())->toBe(JSON_ERROR_NONE)
            ->and($decode)->toBeArray();
        $donnees[$nom] = $decode;
    }

    expect($donnees['staff']['password'])->toBe('Test@2026')
        ->and($donnees['staff']['staff'])->toHaveCount(45);

    $rolesInterdits = ['admin', 'support', 'customer_guest', 'quality_auditor', 'rh_manager', 'it_support'];
    foreach ($donnees['staff']['staff'] as $membre) {
        expect($membre['email'])->toEndWith('@demo.wetchah.test')
            ->and($membre['role'])->not->toBeIn($rolesInterdits);
    }

    // Hôtel : STD, CNF (Chambre Confort), SJR, SPRES
    $codesTypes = array_column($donnees['hotel']['room_types'], 'code');
    expect($codesTypes)->toContain('STD', 'CNF', 'SJR', 'SPRES')
        ->and($codesTypes)->not->toContain('SUP');
    expect($donnees['hotel']['room_cost_sheets'])->toHaveKeys(['STD', 'CNF', 'SJR', 'SPRES']);

    // Tarifs en FCFA entiers (pas des centimes pré-multipliés)
    $preises = array_column($donnees['hotel']['room_types'], 'base_price', 'code');
    expect($preises['STD'])->toBe(25000)
        ->and($preises['CNF'])->toBe(40000)
        ->and($preises['SJR'])->toBe(65000)
        ->and($preises['SPRES'])->toBe(120000);

    // Restaurant & Boutique & Exploitation
    expect($donnees['restaurant']['categories'])->toHaveCount(6)
        ->and($donnees['restaurant']['items'])->toHaveCount(26)
        ->and($donnees['shop']['products'])->toHaveCount(20)
        ->and($donnees['operations']['stock_items'])->toHaveCount(79)
        ->and($donnees['operations']['expenses'])->toHaveCount(20);
});

test('les seeders modulaires respectent les correctifs de schéma et le filtrage par module', function () {
    $staffSeeder = file_get_contents(base_path('demo/Seeders/StaffSeeder.php'));
    expect(strtolower($staffSeeder))->toContain("where mode = 'fixed'")
        ->and(strtolower($staffSeeder))->not->toContain("where kind = 'fixed'");

    $bookingSeeder = file_get_contents(base_path('demo/Seeders/BookingSeeder.php'));
    expect($bookingSeeder)->toContain("'booker_id'              => null");

    $restaurantSeeder = file_get_contents(base_path('demo/Seeders/RestaurantSeeder.php'));
    expect($restaurantSeeder)->toContain('FROM spaces')
        ->and($restaurantSeeder)->toContain('balance_due + ?')
        ->and($restaurantSeeder)->not->toContain('restaurant_spaces')
        ->and($restaurantSeeder)->not->toContain('mobile_money');

    $shopSeeder = file_get_contents(base_path('demo/Seeders/ShopSeeder.php'));
    expect($shopSeeder)->toContain('balance_due + ?')
        ->and($shopSeeder)->toContain("'cash', 'mtn_momo', 'orange_money', 'card'")
        ->and($shopSeeder)->not->toContain('mobile_money');

    $techSeeder = file_get_contents(base_path('demo/Seeders/TechniqueSeeder.php'));
    expect($techSeeder)->toContain("'reopened_count' => 0");
});
