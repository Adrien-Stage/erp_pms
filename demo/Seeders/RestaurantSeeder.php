<?php

namespace Demo\Seeders;

use Demo\Registre;

/**
 * Restauration multi-points de vente (restaurants + bars/cuisines rattachés +
 * espaces banquet) : carte avec visuels, commandes multi-mois et J0, garde-manger,
 * fiches recettes, fiches bar, bouteilles ouvertes, découpes, pertes, inventaires
 * restaurant, buffets et banquets sans chevauchement de salles.
 *
 * Montants convertis en centimes FCFA (* 100).
 */
class RestaurantSeeder extends AbstractModuleSeeder
{
    public const REPERE_COMMANDE = '[demo] Commande de démonstration';

    public function module(): ?string
    {
        return 'restaurant';
    }

    public function label(): string
    {
        return 'Restaurant : points de vente, carte, commandes, garde-manger, bar & banquets';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $restaurantsCount = (int) ($ctx->config['restaurants_count'] ?? 1);
        if ($restaurantsCount <= 0 || ! $this->tableExists('restaurant_menu_items')) {
            return 0;
        }

        $r = $this->data['restaurant'];
        $rng = $ctx->rng;
        $priceFactor = $ctx->priceFactor();
        $crees = 0;

        // 1. Points de vente (restaurants + bars/cuisines rattachés ou excédentaires) & espaces banquet
        $posInfo = $this->ensurePointsOfSale($ctx, $crees);
        $posIds = $posInfo['restaurants'];
        $primaryPosId = $posIds[0] ?? null;

        if ($primaryPosId === null) {
            return $crees;
        }

        // Rattache les employés F&B aux points de vente restaurant
        $this->attachRestaurantStaff($posIds);

        // 2. Carte complète pour chaque restaurant créé
        $allMenuItemsByPos = [];
        $platsParNomPrimary = [];
        foreach ($posIds as $posIdx => $posId) {
            $categories = [];
            foreach ($r['categories'] as $rang => $cat) {
                $reperes = ['point_of_sale_id' => $posId, 'name' => $cat['name']];
                $avant = $this->findId('restaurant_menu_categories', $reperes);
                $categories[$cat['name']] = $this->insertOnce(
                    'restaurant_menu_categories',
                    $reperes,
                    array_merge([
                        'description' => $cat['description'],
                        'sort_order' => $rang,
                        'is_active' => true,
                    ], $this->timestamps())
                );
                if ($avant === null) {
                    $crees++;
                }
            }

            $plats = [];
            $platsParNom = [];
            foreach ($r['items'] as $rang => $item) {
                $reperes = ['point_of_sale_id' => $posId, 'name' => $item['name']];
                $prixCentimes = $rng->roundFcfa((float) $item['price'] * $priceFactor) * 100;
                $typeItem = $item['type'] ?? 'food';
                $imagePath = $typeItem === 'drink' ? 'demo/resto_bar.jpg' : 'demo/resto_plat.jpg';
                $avant = $this->findId('restaurant_menu_items', $reperes);

                if ($avant === null) {
                    $id = $this->insert('restaurant_menu_items', array_merge($reperes, [
                        'restaurant_menu_category_id' => $categories[$item['category']] ?? null,
                        'image_path' => $imagePath,
                        'price' => $prixCentimes,
                        'type' => $typeItem,
                        'meal_services' => $this->json($item['meals']),
                        'sort_order' => $rang,
                        'is_active' => true,
                    ], $this->timestamps()));
                    $crees++;
                } else {
                    $id = $avant;
                    if (Registre::contient($this->pdo, 'restaurant_menu_items', $id)) {
                        $this->pdo->prepare('UPDATE restaurant_menu_items SET price = ?, type = ?, image_path = COALESCE(image_path, ?) WHERE id = ?')
                            ->execute([$prixCentimes, $typeItem, $imagePath, $id]);
                    }
                }

                $info = ['id' => $id, 'name' => $item['name'], 'price' => $prixCentimes, 'type' => $typeItem];
                $plats[] = $info;
                $platsParNom[$item['name']] = $info;
            }
            $allMenuItemsByPos[$posId] = ['plats' => $plats, 'by_name' => $platsParNom];
            if ($posIdx === 0) {
                $platsParNomPrimary = $platsParNom;
            }
        }

        // 3. Garde-manger, recettes & pertes / inventaire restaurant
        $pantryResult = $this->gardeMangerEtRecettes($r, $platsParNomPrimary, $primaryPosId);
        $crees += $pantryResult['crees'];

        // 4. Bar : fiches boissons & bouteilles ouvertes
        $crees += $this->barDrinks($r, $platsParNomPrimary, $primaryPosId);
        $crees += $this->barBottles($ctx, $primaryPosId);

        // 5. Commandes clients multi-mois + J0 + imputations séjour + quarts restaurant
        if ($this->tableExists('restaurant_customer_orders')) {
            $crees += $this->commandesMultiMois($ctx, $r, $allMenuItemsByPos);
        }

        // 6. Buffets (petit-déjeuner / déjeuner)
        $crees += $this->buffets($ctx, $primaryPosId);

        // 7. Découpes vers garde-manger & pertes & inventaire restaurant
        $crees += $this->cutsWasteAndCounts($ctx, $pantryResult['pantry_ids'], $primaryPosId);

        // 8. Banquets multi-mois sans chevauchement de salles
        $crees += $this->banquetsMultiMois($r, $platsParNomPrimary, $primaryPosId, $ctx);

        return $crees;
    }

    /** @return array{restaurants: list<int>} */
    private function ensurePointsOfSale(\Demo\Support\DemoContext $ctx, int &$crees): array
    {
        if (! $this->tableExists('points_of_sale')) {
            return ['restaurants' => []];
        }

        $restosTarget = (int) ($ctx->config['restaurants_count'] ?? 1);
        $barsTarget = (int) ($ctx->config['bars_count'] ?? 1);
        $kitchensTarget = (int) ($ctx->config['kitchens_count'] ?? 1);
        $banquetsTarget = (int) ($ctx->config['banquet_halls_count'] ?? 0);

        $restoNames = ['Le Baleng', 'La Terrasse du Lac', 'Le Grill Panoramique', 'Pavillon Gourmet', 'Bistro Étoile'];
        $existingRestos = $this->pdo->query(
            "SELECT id FROM points_of_sale WHERE kind = 'restauration' AND is_active = true ORDER BY sort_order, id"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $existingRestos = array_map('intval', $existingRestos);

        $posIds = [];
        for ($i = 0; $i < $restosTarget; $i++) {
            if (isset($existingRestos[$i])) {
                $posId = $existingRestos[$i];
            } else {
                $name = $restoNames[$i] ?? ('Restaurant ' . ($i + 1));
                $slug = 'demo-resto-' . ($i + 1);
                $code = 'RST' . ($i + 1);
                $services = ['salle', 'stock'];
                if ($kitchensTarget > $i) {
                    $services[] = 'cuisine';
                }
                if ($barsTarget > $i) {
                    $services[] = 'bar';
                }
                $posId = $this->findId('points_of_sale', ['slug' => $slug]) ?? $this->insert('points_of_sale', array_merge([
                    'code' => $code,
                    'name' => $name,
                    'slug' => $slug,
                    'kind' => 'restauration',
                    'services' => $this->json($services),
                    'service_modes' => $this->json(['dine_in', 'takeaway', 'room_service']),
                    'series_prefix' => 'R' . ($i + 1),
                    'is_active' => true,
                    'sort_order' => $i + 1,
                ], $this->timestamps()));
                $crees++;
            }
            $posIds[] = $posId;
            $ctx->restaurantPosIds[] = $posId;
        }

        // Bars / cuisines excédentaires au-delà du nombre de restaurants -> POS dédiés
        for ($b = $restosTarget; $b < $barsTarget; $b++) {
            $slug = 'demo-bar-' . ($b + 1);
            if ($this->findId('points_of_sale', ['slug' => $slug]) === null) {
                $this->insert('points_of_sale', array_merge([
                    'code' => 'BAR' . ($b + 1),
                    'name' => 'Lounge Bar #' . ($b + 1),
                    'slug' => $slug,
                    'kind' => 'restauration',
                    'services' => $this->json(['bar', 'stock']),
                    'service_modes' => $this->json(['dine_in', 'room_service']),
                    'series_prefix' => 'B' . ($b + 1),
                    'is_active' => true,
                    'sort_order' => 20 + $b,
                ], $this->timestamps()));
                $crees++;
            }
        }
        for ($k = $restosTarget; $k < $kitchensTarget; $k++) {
            $slug = 'demo-cuisine-' . ($k + 1);
            if ($this->findId('points_of_sale', ['slug' => $slug]) === null) {
                $this->insert('points_of_sale', array_merge([
                    'code' => 'CUI' . ($k + 1),
                    'name' => 'Cuisine Centrale #' . ($k + 1),
                    'slug' => $slug,
                    'kind' => 'restauration',
                    'services' => $this->json(['cuisine', 'stock']),
                    'service_modes' => $this->json(['dine_in', 'takeaway']),
                    'series_prefix' => 'C' . ($k + 1),
                    'is_active' => true,
                    'sort_order' => 30 + $k,
                ], $this->timestamps()));
                $crees++;
            }
        }

        // Salles de banquet rattachées aux restaurants
        if ($banquetsTarget > 0 && $this->tableExists('spaces') && $posIds !== []) {
            $hallNames = ['Salon Banquet Baleng', 'Salle Royale Banquet', 'Espace Réception Jardin', 'Salon Privé VIP'];
            for ($h = 0; $h < $banquetsTarget; $h++) {
                $slug = 'demo-banquet-hall-' . ($h + 1);
                $spaceId = $this->findId('spaces', ['slug' => $slug]);
                if ($spaceId === null) {
                    $ownerPosId = $posIds[$h % count($posIds)];
                    $spaceId = $this->insert('spaces', array_merge([
                        'name' => $hallNames[$h] ?? ('Salle Banquet #' . ($h + 1)),
                        'slug' => $slug,
                        'capacity' => 80 + ($h * 40),
                        'point_of_sale_id' => $ownerPosId,
                        'is_active' => true,
                        'sort_order' => $h + 1,
                    ], $this->timestamps()));
                    $crees++;
                }
                $ctx->banquetSpaceIds[] = $spaceId;
            }
        }

        return ['restaurants' => $posIds];
    }

    private function attachRestaurantStaff(array $posIds): void
    {
        if (! $this->tableExists('point_of_sale_user') || $posIds === []) {
            return;
        }

        foreach ($this->data['staff']['staff'] ?? [] as $personne) {
            if (empty($personne['restaurant'])) {
                continue;
            }
            $uid = $this->userIdByEmail($personne['email'], false);
            if ($uid === null) {
                continue;
            }
            foreach ($posIds as $posId) {
                $this->insertOnce('point_of_sale_user', ['point_of_sale_id' => $posId, 'user_id' => $uid], $this->timestamps());
            }
        }
    }

    private function commandesMultiMois(\Demo\Support\DemoContext $ctx, array $r, array $allMenuItemsByPos): int
    {
        $crees = 0;
        $rng = $ctx->rng;
        $timeline = $ctx->timeline;
        $posIds = array_keys($allMenuItemsByPos);

        $serveurs = array_values(array_filter([
            $this->userIdByEmail('kevin.wandji@' . StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('laure.mbouda@' . StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('arnaud.simo@' . StaffSeeder::DOMAINE, false),
        ]));
        $caissier = $this->userIdByEmail('carine.moukoko@' . StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $chefResto = $this->userIdByEmail('serge.djomo@' . StaffSeeder::DOMAINE) ?? $caissier;

        $deja = $this->count('restaurant_customer_orders', 'notes = ?', [self::REPERE_COMMANDE]);
        $sejourEnCours = $this->sejourEnCours();
        $completedBookings = array_values(array_filter($ctx->bookings, fn ($b) => $b['status'] === 'completed'));

        // A. 5 commandes du jour J0 pour l'opérationnel cuisine/bar/salle
        if ($deja === 0) {
            $primaryPosId = $posIds[0];
            $plats = $allMenuItemsByPos[$primaryPosId]['plats'];
            $platsParNom = $allMenuItemsByPos[$primaryPosId]['by_name'];
            $todayOrders = [
                ['statut' => 'served', 'room_charge' => false, 'items' => ['Poulet DG', 'Jus de gingembre'], 'heure' => '09:15:00'],
                ['statut' => 'served', 'room_charge' => true, 'items' => ['Ndolè aux crevettes', 'Bière locale', 'Gâteau au chocolat'], 'heure' => '12:40:00'],
                ['statut' => 'ready', 'room_charge' => false, 'items' => ['Poisson braisé', 'Eau minérale 1,5 L'], 'heure' => '13:05:00'],
                ['statut' => 'preparing', 'room_charge' => false, 'items' => ['Côtes de porc grillées', 'Verre de rhum (5 cl)'], 'heure' => '13:20:00'],
                ['statut' => 'pending', 'room_charge' => false, 'items' => ['Poulet braisé entier', 'Cocktail Daiquiri'], 'heure' => '13:35:00'],
            ];

            foreach ($todayOrders as $idx => $spec) {
                $lignes = [];
                $total = 0;
                foreach ($spec['items'] as $itemName) {
                    $plat = $platsParNom[$itemName] ?? $plats[0];
                    $qte = ($idx === 1 && $itemName === 'Bière locale') ? 2 : 1;
                    $lignes[] = ['plat' => $plat, 'qte' => $qte];
                    $total += $plat['price'] * $qte;
                }
                $quand = $timeline->today->format('Y-m-d ') . $spec['heure'];
                $serveur = $serveurs !== [] ? $serveurs[$idx % count($serveurs)] : $caissier;
                $bookingLink = ($spec['room_charge'] && $sejourEnCours !== null) ? $sejourEnCours : null;

                $crees += $this->insertOrderWithLines(
                    posId: $primaryPosId,
                    table: $this->cycle($r['tables'], $idx),
                    covers: 1 + ($idx % 3),
                    statut: $spec['statut'],
                    total: $total,
                    lignes: $lignes,
                    quand: $quand,
                    serveur: $serveur ?? $chefResto,
                    caissier: $caissier,
                    method: $bookingLink ? 'room_charge' : $rng->pick(['cash', 'mobile_money', 'card']),
                    booking: $bookingLink
                );
            }
        }

        // B. Commandes mensuelles réparties du start_date à hier selon capacité
        $months = $timeline->months();
        $yesterday = $timeline->today->subDay();
        foreach ($months as $mIdx => $m) {
            if ($m['start']->greaterThan($yesterday)) {
                continue;
            }
            $nbOrdersMonth = max(6, min(45, (int) round($m['days'] * max(0.5, count($posIds) * 0.65 + $ctx->totalRoomsConfigured() * 0.05) * $m['factor'])));
            for ($o = 0; $o < $nbOrdersMonth; $o++) {
                $posId = $posIds[($mIdx + $o) % count($posIds)];
                $plats = $allMenuItemsByPos[$posId]['plats'];
                $dayOffset = $rng->int(0, max(0, (int) $m['start']->diffInDays($m['end']->greaterThan($yesterday) ? $yesterday : $m['end'])));
                $orderDate = $m['start']->addDays($dayOffset);
                $hour = $rng->pickWeighted([12 => 30, 13 => 25, 19 => 20, 20 => 15, 21 => 10]);
                $quand = $orderDate->format('Y-m-d ') . sprintf('%02d:%02d:00', $hour, $rng->int(0, 55));

                $lignes = [];
                $total = 0;
                $lineCount = $rng->int(2, 4);
                for ($l = 0; $l < $lineCount; $l++) {
                    $plat = $rng->pick($plats);
                    $qte = $rng->chance(0.25) ? 2 : 1;
                    $lignes[] = ['plat' => $plat, 'qte' => $qte];
                    $total += $plat['price'] * $qte;
                }

                $isCancelled = $rng->chance($ctx->edgeRate() * 0.25);
                $statut = $isCancelled ? 'cancelled' : 'served';
                $bookingLink = (! $isCancelled && $completedBookings !== [] && $rng->chance(0.18))
                    ? ['id' => $rng->pick($completedBookings)['id'], 'customer_id' => null, 'customer_name' => 'Client Hôtel']
                    : null;

                $crees += $this->insertOrderWithLines(
                    posId: $posId,
                    table: $rng->pick($r['tables']),
                    covers: $rng->int(1, 5),
                    statut: $statut,
                    total: $total,
                    lignes: $lignes,
                    quand: $quand,
                    serveur: $serveurs !== [] ? $rng->pick($serveurs) : $chefResto,
                    caissier: $caissier,
                    method: $isCancelled ? null : ($bookingLink ? 'room_charge' : $rng->pick(['cash', 'mobile_money', 'card'])),
                    booking: $bookingLink
                );
            }
        }

        // Quarts restaurant ouverts/fermés
        if ($this->tableExists('restaurant_shifts') && $serveurs !== []) {
            $openTs = $timeline->today->format('Y-m-d 07:30:00');
            if ($this->findId('restaurant_shifts', ['user_id' => $serveurs[0], 'opened_at' => $openTs]) === null) {
                $this->insert('restaurant_shifts', array_merge([
                    'user_id' => $serveurs[0],
                    'opened_at' => $openTs,
                    'closed_at' => null,
                ], $this->timestamps($openTs)));
                $crees++;
            }
        }

        return $crees;
    }

    private function insertOrderWithLines(
        int $posId,
        string $table,
        int $covers,
        string $statut,
        int $total,
        array $lignes,
        string $quand,
        ?int $serveur,
        ?int $caissier,
        ?string $method,
        ?array $booking,
    ): int {
        $crees = 0;
        $paye = $statut === 'served';
        $bookingId = $booking['id'] ?? null;

        $commandeId = $this->insert('restaurant_customer_orders', array_merge([
            'point_of_sale_id' => $posId,
            'table_number' => $table,
            'covers' => $covers,
            'order_type' => 'standard',
            'is_complimentary' => false,
            'customer_name' => $booking['customer_name'] ?? null,
            'booking_id' => $bookingId,
            'status' => $statut,
            'total_amount' => $total,
            'notes' => self::REPERE_COMMANDE,
            'placed_at' => $quand,
            'source' => 'dine_in',
            'created_by' => $serveur ?? $caissier,
            'assigned_server_id' => $statut === 'pending' ? null : $serveur,
            'assigned_at' => $statut === 'pending' ? null : $quand,
            'sent_to_kitchen_at' => $statut === 'pending' ? null : $quand,
            'ready_at' => in_array($statut, ['ready', 'served'], true) ? $quand : null,
            'served_at' => $statut === 'served' ? $quand : null,
            'payment_status' => $paye ? 'paid' : 'unpaid',
            'payment_method' => $method,
            'amount_paid' => $paye ? $total : 0,
            'paid_at' => $paye ? $quand : null,
            'paid_by' => $paye ? $caissier : null,
        ], $this->timestamps($quand)));
        $crees++;

        if ($bookingId !== null && ! empty($booking['customer_id']) && $this->tableExists('folio_items')) {
            $folioId = $this->insert('folio_items', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => (int) $booking['customer_id'],
                'type' => 'restaurant',
                'description' => "Restaurant ({$table}) — Commande #{$commandeId}",
                'quantity' => 1,
                'unit_price' => $total,
                'total_price' => $total,
                'is_complimentary' => false,
                'earns_points' => true,
                'recorded_by' => $caissier,
                'occurred_at' => $quand,
            ], $this->timestamps($quand)));
            $crees++;

            $this->pdo->prepare('UPDATE restaurant_customer_orders SET folio_item_id = ? WHERE id = ?')
                ->execute([$folioId, $commandeId]);
            $this->pdo->prepare(
                'UPDATE bookings SET extras_amount = extras_amount + ?, total_amount = total_amount + ?, balance_due = balance_due + ? WHERE id = ?'
            )->execute([$total, $total, $total, $bookingId]);
        }

        foreach ($lignes as $ligne) {
            $isBeverage = ($ligne['plat']['type'] ?? 'food') === 'drink';
            $this->insert('restaurant_customer_order_items', array_merge([
                'restaurant_customer_order_id' => $commandeId,
                'restaurant_menu_item_id' => $ligne['plat']['id'],
                'item_name' => $ligne['plat']['name'],
                'unit_price' => $ligne['plat']['price'],
                'quantity' => $ligne['qte'],
                'item_total' => $ligne['plat']['price'] * $ligne['qte'],
                'is_beverage' => $isBeverage,
                'station_status' => in_array($statut, ['ready', 'served'], true) ? 'ready' : ($statut === 'preparing' ? 'preparing' : 'pending'),
                'kitchen_status' => $isBeverage ? null : (in_array($statut, ['ready', 'served'], true) ? 'ready' : 'preparing'),
            ], $this->timestamps($quand)));
            $crees++;
        }

        return $crees;
    }

    /** @return array{crees: int, pantry_ids: list<int>} */
    private function gardeMangerEtRecettes(array $r, array $platsParNom, ?int $posId): array
    {
        if (! $this->tableExists('restaurant_pantry_items') || ! $this->tableExists('restaurant_pantry_categories')) {
            return ['crees' => 0, 'pantry_ids' => []];
        }

        $crees = 0;
        $cats = [];
        foreach ($r['pantry_categories'] ?? [] as $rang => $catName) {
            $reperes = $posId !== null ? ['point_of_sale_id' => $posId, 'name' => $catName] : ['name' => $catName];
            $avant = $this->findId('restaurant_pantry_categories', $reperes);
            $cats[$catName] = $this->insertOnce('restaurant_pantry_categories', $reperes, array_merge([
                'sort_order' => $rang, 'is_active' => true,
            ], $this->timestamps()));
            if ($avant === null) {
                $crees++;
            }
        }

        $stockParNom = [];
        if ($this->tableExists('stock_items')) {
            foreach ($this->pdo->query('SELECT id, name FROM stock_items')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
                $stockParNom[$s['name']] = (int) $s['id'];
            }
        }

        $pantryParNom = [];
        $pantryIds = [];
        foreach ($r['pantry_items'] ?? [] as $item) {
            $reperes = $posId !== null ? ['point_of_sale_id' => $posId, 'name' => $item['name']] : ['name' => $item['name']];
            $avant = $this->findId('restaurant_pantry_items', $reperes);
            $costCentimes = (int) ($item['cost_price'] ?? 0) * 100;
            $purchPrice = isset($item['purchase_price']) ? (int) $item['purchase_price'] * 100 : null;
            $stockId = isset($item['stock_item']) ? ($stockParNom[$item['stock_item']] ?? null) : null;

            $id = $this->insertOnce('restaurant_pantry_items', $reperes, array_merge([
                'restaurant_pantry_category_id' => $cats[$item['category']] ?? null,
                'stock_item_id' => $stockId,
                'unit' => $item['unit'],
                'is_prepared' => (bool) ($item['is_prepared'] ?? false),
                'purchase_conversion' => $item['purchase_conversion'] ?? 1,
                'purchase_price' => $purchPrice,
                'current_stock' => $item['current_stock'],
                'min_stock' => $item['min_stock'],
                'cost_price' => $costCentimes,
                'average_cost' => $costCentimes,
                'is_active' => true,
            ], $this->timestamps()));
            $pantryParNom[$item['name']] = $id;
            $pantryIds[] = $id;
            if ($avant === null) {
                $crees++;
            }
        }

        if ($this->tableExists('restaurant_recipes') && $this->tableExists('restaurant_recipe_lines')) {
            foreach ($r['recipes'] ?? [] as $recette) {
                $type = $recette['type'] ?? 'dish';
                $menuId = isset($recette['menu_item']) ? ($platsParNom[$recette['menu_item']]['id'] ?? null) : null;
                $prodId = isset($recette['produces_pantry_item']) ? ($pantryParNom[$recette['produces_pantry_item']] ?? null) : null;
                $reperes = $type === 'prep' ? ['produces_pantry_item_id' => $prodId] : ['restaurant_menu_item_id' => $menuId];
                if (reset($reperes) === null) {
                    continue;
                }
                $avant = $this->findId('restaurant_recipes', $reperes);
                $recetteId = $this->insertOnce('restaurant_recipes', $reperes, array_merge([
                    'point_of_sale_id' => $posId,
                    'name' => $recette['name'],
                    'type' => $type,
                    'yield_quantity' => $recette['yield_quantity'] ?? 1,
                    'notes' => $recette['notes'] ?? null,
                    'is_active' => true,
                ], $this->timestamps()));
                if ($avant === null) {
                    $crees++;
                }

                foreach ($recette['lines'] ?? [] as $ligne) {
                    $ingId = $pantryParNom[$ligne['pantry_item']] ?? null;
                    if ($ingId === null) {
                        continue;
                    }
                    $ligneAvant = $this->findId('restaurant_recipe_lines', [
                        'restaurant_recipe_id' => $recetteId,
                        'restaurant_pantry_item_id' => $ingId,
                    ]);
                    $this->insertOnce('restaurant_recipe_lines', [
                        'restaurant_recipe_id' => $recetteId,
                        'restaurant_pantry_item_id' => $ingId,
                    ], array_merge([
                        'quantity' => $ligne['quantity'],
                        'waste_percent' => $ligne['waste_percent'] ?? 0,
                    ], $this->timestamps()));
                    if ($ligneAvant === null) {
                        $crees++;
                    }
                }
            }
        }

        return ['crees' => $crees, 'pantry_ids' => $pantryIds];
    }

    private function barDrinks(array $r, array $platsParNom, ?int $posId): int
    {
        if (! $this->tableExists('restaurant_bar_drinks') || empty($r['bar_drinks'])) {
            return 0;
        }
        $stockParNom = [];
        if ($this->tableExists('stock_items')) {
            foreach ($this->pdo->query('SELECT id, name FROM stock_items')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
                $stockParNom[$s['name']] = (int) $s['id'];
            }
        }
        $crees = 0;
        foreach ($r['bar_drinks'] as $drink) {
            $menuId = $platsParNom[$drink['menu_item']]['id'] ?? null;
            if ($menuId === null || $this->findId('restaurant_bar_drinks', ['restaurant_menu_item_id' => $menuId]) !== null) {
                continue;
            }
            $lines = [];
            foreach ($drink['lines'] ?? [] as $l) {
                $stockId = $stockParNom[$l['stock_item']] ?? null;
                if ($stockId !== null) {
                    $lines[] = ['stock_item_id' => $stockId, 'quantity' => $l['quantity'], 'unit' => $l['unit']];
                }
            }
            if ($lines !== []) {
                $this->insert('restaurant_bar_drinks', array_merge([
                    'restaurant_menu_item_id' => $menuId,
                    'point_of_sale_id' => $posId,
                    'serving_mode' => $drink['serving_mode'] ?? 'bottle',
                    'lines' => $this->json($lines),
                    'is_active' => true,
                ], $this->timestamps()));
                $crees++;
            }
        }

        return $crees;
    }

    private function barBottles(\Demo\Support\DemoContext $ctx, int $posId): int
    {
        if (! $this->tableExists('restaurant_bar_bottles') || ! $this->tableExists('service_stores')) {
            return 0;
        }
        $barStoreId = $this->findId('service_stores', ['department' => 'restaurant'])
            ?? ($ctx->serviceStoreIds !== [] ? reset($ctx->serviceStoreIds) : null);
        $spiritItem = $this->pdo->query("SELECT id, average_cost FROM stock_items WHERE lower(name) LIKE '%whisky%' OR lower(name) LIKE '%rhum%' LIMIT 1")
            ->fetch(\PDO::FETCH_ASSOC);
        if (! $barStoreId || ! $spiritItem) {
            return 0;
        }
        $openingKey = sprintf('00000000-0000-4000-9000-%012d', (int) $spiritItem['id']);
        if ($this->findId('restaurant_bar_bottles', ['opening_key' => $openingKey]) !== null) {
            return 0;
        }
        $this->insert('restaurant_bar_bottles', array_merge([
            'service_store_id' => (int) $barStoreId,
            'stock_item_id' => (int) $spiritItem['id'],
            'capacity_ml' => 750,
            'remaining_ml' => 450,
            'opening_cost' => (int) $spiritItem['average_cost'],
            'opened_by' => $this->userIdByEmail('nadia.bello@' . StaffSeeder::DOMAINE) ?? $this->anyUserId(),
            'opening_key' => $openingKey,
        ], $this->timestamps($ctx->timeline->today->format('Y-m-d 11:00:00'))));

        return 1;
    }

    private function buffets(\Demo\Support\DemoContext $ctx, int $posId): int
    {
        if (! $this->tableExists('restaurant_buffet_services') || ! $this->tableExists('restaurant_buffet_entries')) {
            return 0;
        }
        $crees = 0;
        $caissier = $this->userIdByEmail('carine.moukoko@' . StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $adultPrice = $ctx->rng->roundFcfa(12000 * $ctx->priceFactor()) * 100;
        $childPrice = (int) round($adultPrice * 0.5);

        foreach ($ctx->timeline->months() as $m) {
            $svcDate = $m['end']->toDateString();
            if ($this->findId('restaurant_buffet_services', ['point_of_sale_id' => $posId, 'service_date' => $svcDate, 'meal_service' => 'breakfast']) !== null) {
                continue;
            }
            $isToday = $svcDate === $ctx->timeline->today->toDateString();
            $svcId = $this->insert('restaurant_buffet_services', array_merge([
                'point_of_sale_id' => $posId,
                'service_date' => $svcDate,
                'meal_service' => 'breakfast',
                'adult_price' => $adultPrice,
                'child_price' => $childPrice,
                'status' => $isToday ? 'open' : 'closed',
                'opened_by' => $caissier,
                'opened_at' => $svcDate . ' 06:30:00',
                'closed_by' => $isToday ? null : $caissier,
                'closed_at' => $isToday ? null : $svcDate . ' 10:30:00',
            ], $this->timestamps($svcDate . ' 06:30:00')));
            $crees++;

            $adults = $ctx->rng->int(4, 15);
            $children = $ctx->rng->int(0, 4);
            $this->insert('restaurant_buffet_entries', array_merge([
                'restaurant_buffet_service_id' => $svcId,
                'point_of_sale_id' => $posId,
                'adults' => $adults,
                'children' => $children,
                'amount' => $adults * $adultPrice + $children * $childPrice,
                'payment_method' => $ctx->rng->pick(['cash', 'card', 'mobile_money']),
                'recorded_by' => $caissier,
                'notes' => "[demo] Entrées buffet {$m['label']}",
            ], $this->timestamps($svcDate . ' 08:30:00')));
            $crees++;
        }

        return $crees;
    }

    private function cutsWasteAndCounts(\Demo\Support\DemoContext $ctx, array $pantryIds, int $posId): int
    {
        if ($pantryIds === []) {
            return 0;
        }
        $crees = 0;
        $chefId = $this->userIdByEmail('brice.tcheuffa@' . StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $date = $ctx->timeline->today->subDays(2)->format('Y-m-d 10:00:00');

        if ($this->tableExists('restaurant_waste_logs') && $this->findId('restaurant_waste_logs', ['reference' => 'PERTE-DEMO-001']) === null) {
            $this->insert('restaurant_waste_logs', array_merge([
                'reference' => 'PERTE-DEMO-001',
                'restaurant_pantry_item_id' => $pantryIds[0],
                'quantity' => 1.5,
                'unit_cost' => 350000,
                'total_cost' => 525000,
                'reason' => 'spoilage',
                'department' => 'cuisine',
                'notes' => '[demo] Démarque fraîcheur garde-manger',
                'recorded_by' => $chefId,
            ], $this->timestamps($date)));
            $crees++;
        }

        if ($this->tableExists('stock_cuts') && $this->tableExists('stock_cut_lines') && $ctx->stockItems !== [] && $this->findId('stock_cuts', ['number' => 'DEC-DEMO-0001']) === null) {
            $meat = $ctx->stockItems[0];
            $cutId = $this->insert('stock_cuts', array_merge([
                'number' => 'DEC-DEMO-0001',
                'stock_item_id' => $meat['id'],
                'point_of_sale_id' => $posId,
                'quantity' => 5,
                'unit_cost' => $meat['cost_cents'],
                'total_value' => 5 * $meat['cost_cents'],
                'cut_by' => $chefId,
                'cut_at' => $date,
                'notes' => '[demo] Découpe et portionnement garde-manger',
            ], $this->timestamps($date)));
            $crees++;

            $this->insert('stock_cut_lines', array_merge([
                'stock_cut_id' => $cutId,
                'restaurant_pantry_item_id' => $pantryIds[0],
                'label' => 'Portions calibrées cuisine',
                'quantity' => 5,
                'pantry_quantity' => 20,
                'value' => 5 * $meat['cost_cents'],
                'unit_cost' => intdiv(5 * $meat['cost_cents'], 20),
            ], $this->timestamps($date)));
            $crees++;
        }

        return $crees;
    }

    private function banquetsMultiMois(array $r, array $platsParNom, int $posId, \Demo\Support\DemoContext $ctx): int
    {
        if (! $this->tableExists('restaurant_banquets')) {
            return 0;
        }

        $crees = 0;
        $spacePool = array_values(array_unique(array_merge($ctx->banquetSpaceIds, $ctx->eventSpaceIds)));
        $fallbackSpaceId = $spacePool[0] ?? $this->espaceId($posId);
        $chefResto = $this->userIdByEmail('serge.djomo@' . StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $caissier = $this->userIdByEmail('carine.moukoko@' . StaffSeeder::DOMAINE) ?? $chefResto;
        $clients = $ctx->customerIds !== [] ? $ctx->customerIds : $this->ids('customers', 'notes = ?', [CustomerSeeder::MARQUEUR]);

        // 1. Banquets J+ à venir depuis restaurant.json
        foreach ($r['banquets'] ?? [] as $rang => $bq) {
            if ($this->findId('restaurant_banquets', ['reference' => $bq['reference']]) !== null) {
                continue;
            }
            $eventDate = $ctx->timeline->today->addDays((int) ($bq['event_date_offset'] ?? (5 + $rang * 3)));
            if ($fallbackSpaceId !== null) {
                $ctx->timeline->tryReserveSpace($fallbackSpaceId, $eventDate);
            }
            $prixCouvert = $ctx->rng->roundFcfa((float) $bq['price_per_cover'] * $ctx->priceFactor()) * 100;
            $extras = (int) ($bq['extras_amount'] ?? 0) * 100;
            $total = (int) $bq['covers'] * $prixCouvert + $extras;
            $acompteExige = (int) ($bq['deposit_required'] ?? 0) * 100;
            $estConfirme = ($bq['status'] ?? 'devis') === 'confirme';

            $menuItems = array_map(fn (array $m): array => [
                'course' => $m['course'],
                'menu_item_id' => $platsParNom[$m['name']]['id'] ?? null,
                'name' => $m['name'],
                'unit_price' => (int) ($m['unit_price'] ?? 0) * 100,
                'notes' => $m['notes'] ?? null,
            ], $bq['menu_items'] ?? []);

            $banquetId = $this->insert('restaurant_banquets', array_merge([
                'point_of_sale_id' => $posId,
                'reference' => $bq['reference'],
                'title' => $bq['title'],
                'customer_id' => $clients[$rang % max(1, count($clients))] ?? null,
                'client_name' => $bq['client_name'],
                'client_phone' => $bq['client_phone'] ?? null,
                'client_email' => $bq['client_email'] ?? null,
                'event_date' => $eventDate->toDateString(),
                'start_time' => $bq['start_time'] ?? null,
                'end_time' => $bq['end_time'] ?? null,
                'space_id' => $fallbackSpaceId,
                'covers' => (int) $bq['covers'],
                'price_per_cover' => $prixCouvert,
                'extras_amount' => $extras,
                'total_amount' => $total,
                'deposit_required' => $acompteExige,
                'menu' => $bq['menu'] ?? null,
                'menu_items' => $this->json($menuItems),
                'status' => $bq['status'] ?? 'devis',
                'source' => $bq['source'] ?? 'restaurant',
                'notes' => $bq['notes'] ?? '[demo] Banquet de démonstration',
                'created_by' => $chefResto,
                'confirmed_at' => $estConfirme ? $ctx->timeline->today->subDays(2)->format('Y-m-d 15:00:00') : null,
            ], $this->timestamps($ctx->timeline->today->subDays(3)->format('Y-m-d 11:00:00'))));
            $crees++;

            $payeCentimes = (int) ($bq['paid_amount'] ?? 0) * 100;
            if ($payeCentimes > 0 && $this->tableExists('restaurant_banquet_payments')) {
                $this->insert('restaurant_banquet_payments', array_merge([
                    'restaurant_banquet_id' => $banquetId,
                    'reference' => 'BQT-PAY-' . $bq['reference'],
                    'kind' => 'acompte',
                    'amount' => $payeCentimes,
                    'payment_method' => $bq['payment_method'] ?? 'transfer',
                    'paid_by' => $caissier,
                    'paid_at' => $ctx->timeline->today->subDays(2)->format('Y-m-d 15:00:00'),
                    'notes' => '[demo] Acompte banquet confirmé',
                ], $this->timestamps($ctx->timeline->today->subDays(2)->format('Y-m-d 15:00:00'))));
                $crees++;
            }
        }

        // 2. Banquets historiques mensuels (facturés & soldés pour alimenter le chiffre d'affaires MICE)
        if ($spacePool !== []) {
            $yesterday = $ctx->timeline->today->subDay();
            $events = ['Dîner de gala annuel', 'Séminaire d’entreprise', 'Mariage & réception', 'Cocktail diplomatique', 'Atelier de formation'];
            $seq = 10;
            foreach ($ctx->timeline->months() as $mIdx => $m) {
                if ($m['start']->greaterThan($yesterday)) {
                    continue;
                }
                $nbEvents = max(1, count($spacePool));
                for ($e = 0; $e < $nbEvents; $e++) {
                    $ref = 'DEMO-BQ-' . str_pad((string) $seq++, 3, '0', STR_PAD_LEFT);
                    if ($this->findId('restaurant_banquets', ['reference' => $ref]) !== null) {
                        continue;
                    }
                    $spaceId = $spacePool[$e % count($spacePool)];
                    $maxDate = $m['end']->greaterThan($yesterday) ? $yesterday : $m['end'];
                    $evDate = $m['start']->addDays($ctx->rng->int(0, max(0, (int) $m['start']->diffInDays($maxDate))));
                    if (! $ctx->timeline->tryReserveSpace($spaceId, $evDate)) {
                        continue;
                    }
                    $covers = $ctx->rng->int(40, 140);
                    $priceCover = $ctx->rng->roundFcfa(22000 * $ctx->priceFactor()) * 100;
                    $total = $covers * $priceCover;

                    $bId = $this->insert('restaurant_banquets', array_merge([
                        'point_of_sale_id' => $posId,
                        'reference' => $ref,
                        'title' => $events[($mIdx + $e) % count($events)] . ' — ' . $m['label'],
                        'customer_id' => $clients[($mIdx + $e) % max(1, count($clients))] ?? null,
                        'client_name' => 'Organisation ' . $ref,
                        'event_date' => $evDate->toDateString(),
                        'start_time' => '18:00',
                        'end_time' => '23:30',
                        'space_id' => $spaceId,
                        'covers' => $covers,
                        'price_per_cover' => $priceCover,
                        'extras_amount' => 0,
                        'total_amount' => $total,
                        'deposit_required' => (int) round($total * 0.40),
                        'menu_items' => $this->json([]),
                        'status' => 'termine',
                        'source' => 'restaurant',
                        'notes' => '[demo] Banquet historique soldé',
                        'created_by' => $chefResto,
                        'confirmed_at' => $evDate->subDays(5)->format('Y-m-d 12:00:00'),
                    ], $this->timestamps($evDate->subDays(10)->format('Y-m-d 10:00:00'))));
                    $crees++;

                    if ($this->tableExists('restaurant_banquet_payments')) {
                        $this->insert('restaurant_banquet_payments', array_merge([
                            'restaurant_banquet_id' => $bId,
                            'reference' => 'BQT-PAY-' . $ref,
                            'kind' => 'solde',
                            'amount' => $total,
                            'payment_method' => 'transfer',
                            'paid_by' => $caissier,
                            'paid_at' => $evDate->format('Y-m-d 22:00:00'),
                            'notes' => '[demo] Règlement complet banquet',
                        ], $this->timestamps($evDate->format('Y-m-d 22:00:00'))));
                        $crees++;
                    }
                }
            }
        }

        return $crees;
    }

    private function espaceId(int $posId): ?int
    {
        if (! $this->tableExists('spaces')) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id FROM spaces WHERE is_active = true AND (point_of_sale_id = ? OR point_of_sale_id IS NULL) ORDER BY id LIMIT 1'
        );
        $stmt->execute([$posId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /** @return array{id:int, customer_id:int, customer_name:string}|null */
    private function sejourEnCours(): ?array
    {
        if (! $this->tableExists('bookings')) {
            return null;
        }
        $row = $this->pdo->query(
            "SELECT b.id, b.customer_id, c.first_name, c.last_name
             FROM bookings b JOIN customers c ON c.id = b.customer_id
             WHERE b.status = 'checked_in' AND b.booking_number LIKE 'DEMO-%'
             ORDER BY b.id LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'customer_id' => (int) $row['customer_id'],
            'customer_name' => trim($row['first_name'] . ' ' . $row['last_name']),
        ];
    }
}
