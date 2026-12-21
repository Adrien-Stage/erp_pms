<?php

namespace Demo\Seeders;

use Demo\Registre;

/**
 * Catégories (STD, CNF, SJR, SPRES), capacité exacte de chambres demandée,
 * tarifs saisonniers, images chambres, prestations annexes, formules, fiches
 * de coûts et salles de fêtes polyvalentes.
 *
 * Tous les prix sont saisis en FCFA dans hotel.json et convertis en centimes (* 100).
 */
class HotelSeeder extends AbstractModuleSeeder
{
    private const IMAGE_BY_TYPE = [
        'STD' => 'demo/room_std.jpg',
        'CNF' => 'demo/room_conf.jpg',
        'SJR' => 'demo/room_suite.jpg',
        'SPRES' => 'demo/room_suite.jpg',
    ];

    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Catégories, chambres, tarifs, formules, fiches coûts & salles de fêtes';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $rng = $ctx->rng;
        $h = $this->data['hotel'];
        $priceFactor = $ctx->priceFactor();
        $crees = 0;

        // 1. Catégories de chambres (STD, CNF, SJR, SPRES)
        $categories = [];
        $typesMeta = [];

        foreach ($h['room_types'] as $rang => $type) {
            $baseFcfa = $rng->roundFcfa((float) $type['base_price'] * $priceFactor);
            $prixCentimes = $baseFcfa * 100;
            $litSuppCentimes = $rng->roundFcfa((float) ($type['extra_bed_price'] ?? 0) * $priceFactor) * 100;

            $avant = $this->findId('room_types', ['code' => $type['code']]);
            if ($avant === null) {
                $catId = $this->insert('room_types', array_merge([
                    'code' => $type['code'],
                    'name' => $type['name'],
                    'description' => $type['description'],
                    'base_capacity' => $type['base_capacity'],
                    'max_capacity' => $type['max_capacity'],
                    'base_price' => $prixCentimes,
                    'size_sqm' => $type['size_sqm'] ?? null,
                    'bed_configuration' => $type['bed_configuration'] ?? null,
                    'includes_breakfast' => (bool) ($type['includes_breakfast'] ?? false),
                    'allows_extra_bed' => (bool) ($type['allows_extra_bed'] ?? false),
                    'extra_bed_price' => $litSuppCentimes,
                    'amenities' => $this->json($type['amenities']),
                    'sort_order' => $rang,
                    'is_active' => true,
                ], $this->timestamps()));
                $crees++;
            } else {
                $catId = $avant;
                if (Registre::contient($this->pdo, 'room_types', $catId)) {
                    $this->pdo->prepare(
                        'UPDATE room_types SET name = ?, base_price = ?, extra_bed_price = ? WHERE id = ?'
                    )->execute([$type['name'], $prixCentimes, $litSuppCentimes, $catId]);
                }
            }

            $categories[$type['code']] = $catId;
            $ctx->roomTypeIdsByCode[$type['code']] = $catId;
            $typesMeta[$type['code']] = [
                'id' => $catId,
                'price_cents' => $prixCentimes,
                'base_capacity' => (int) $type['base_capacity'],
                'max_capacity' => (int) $type['max_capacity'],
            ];
        }

        // 2. Chambres selon le décompte exact demandé par catégorie (0 autorisé)
        $countsByCode = [
            'STD' => (int) ($ctx->config['rooms_standard'] ?? 6),
            'CNF' => (int) ($ctx->config['rooms_comfort'] ?? 4),
            'SJR' => (int) ($ctx->config['rooms_junior_suite'] ?? 2),
            'SPRES' => (int) ($ctx->config['rooms_presidential_suite'] ?? 0),
        ];

        $floorBaseByCode = [
            'STD' => 1,
            'CNF' => 2,
            'SJR' => 3,
            'SPRES' => 4,
        ];

        $globalIdx = 0;
        foreach ($countsByCode as $code => $targetCount) {
            $meta = $typesMeta[$code] ?? null;
            if ($meta === null || $targetCount <= 0) {
                continue;
            }

            $floorStart = $floorBaseByCode[$code];
            $seqOnCode = 1;
            $createdForType = 0;

            while ($createdForType < $targetCount) {
                $floorOffset = intdiv($seqOnCode - 1, 20);
                $numInFloor = (($seqOnCode - 1) % 20) + 1;
                $floor = (string) ($floorStart + $floorOffset);
                $roomNumber = sprintf('%d%02d', $floorStart + $floorOffset, $numInFloor);
                $seqOnCode++;

                $existingId = $this->findId('rooms', ['number' => $roomNumber]);
                if ($existingId !== null && ! Registre::contient($this->pdo, 'rooms', $existingId)) {
                    // Évite d'écraser une chambre réelle portant ce numéro ; passe au suivant.
                    continue;
                }

                $roomId = $existingId ?? $this->insert('rooms', array_merge([
                    'room_type_id' => $meta['id'],
                    'number' => $roomNumber,
                    'floor' => $floor,
                    'view_type' => $this->cycle($h['views'], $globalIdx),
                    'status' => 'available',
                    'is_active' => true,
                ], $this->timestamps()));

                if ($existingId === null) {
                    $crees++;
                }

                if ($this->tableExists('room_images')) {
                    $imgPath = self::IMAGE_BY_TYPE[$code] ?? 'demo/room_std.jpg';
                    if ($this->findId('room_images', ['room_id' => $roomId, 'path' => $imgPath]) === null) {
                        $this->insert('room_images', array_merge([
                            'room_id' => $roomId,
                            'path' => $imgPath,
                            'sort_order' => 0,
                        ], $this->timestamps()));
                        $crees++;
                    }
                }

                $ctx->rooms[] = [
                    'id' => $roomId,
                    'number' => $roomNumber,
                    'room_type_id' => $meta['id'],
                    'type_code' => $code,
                    'price_cents' => $meta['price_cents'],
                    'base_capacity' => $meta['base_capacity'],
                    'max_capacity' => $meta['max_capacity'],
                ];

                $createdForType++;
                $globalIdx++;
            }
        }

        // 3. Tarifs dynamiques (room_rates) : Week-end & Haute saison fin d'année
        if ($this->tableExists('room_rates')) {
            $yearStart = $ctx->timeline->start->startOfYear()->toDateString();
            $yearEnd = $ctx->timeline->today->endOfYear()->toDateString();
            $highStart = $ctx->timeline->today->year . '-11-15';
            $highEnd = $ctx->timeline->today->year . '-12-31';

            foreach ($typesMeta as $code => $meta) {
                $weekendName = "Tarif Week-end — {$code}";
                if ($this->findId('room_rates', ['room_type_id' => $meta['id'], 'name' => $weekendName]) === null) {
                    $this->insert('room_rates', array_merge([
                        'room_type_id' => $meta['id'],
                        'name' => $weekendName,
                        'rate_type' => 'weekly',
                        'start_date' => $yearStart,
                        'end_date' => $yearEnd,
                        'days_of_week' => $this->json([5, 6]),
                        'price_adjustment_type' => 'percentage',
                        'price_adjustment' => 10,
                        'is_active' => true,
                        'priority' => 5,
                    ], $this->timestamps()));
                    $crees++;
                }

                $highName = "Haute Saison Fêtes — {$code}";
                if ($this->findId('room_rates', ['room_type_id' => $meta['id'], 'name' => $highName]) === null) {
                    $this->insert('room_rates', array_merge([
                        'room_type_id' => $meta['id'],
                        'name' => $highName,
                        'rate_type' => 'seasonal',
                        'start_date' => $highStart,
                        'end_date' => $highEnd,
                        'days_of_week' => null,
                        'price_adjustment_type' => 'percentage',
                        'price_adjustment' => 15,
                        'is_active' => true,
                        'priority' => 8,
                    ], $this->timestamps()));
                    $crees++;
                }
            }
        }

        // 4. Prestations annexes
        $servicesParNom = [];
        if ($this->tableExists('service_items')) {
            foreach ($h['service_items'] ?? [] as $rang => $svc) {
                $id = $this->findId('service_items', ['category' => $svc['category'], 'name' => $svc['name']]);
                if ($id === null) {
                    $svcPrice = $rng->roundFcfa((float) $svc['price'] * $priceFactor) * 100;
                    $id = $this->insert('service_items', array_merge([
                        'category' => $svc['category'],
                        'name' => $svc['name'],
                        'description' => $svc['description'] ?? null,
                        'price' => $svcPrice,
                        'duration_minutes' => $svc['duration_minutes'] ?? null,
                        'sort_order' => $rang,
                        'is_active' => true,
                    ], $this->timestamps()));
                    $crees++;
                }
                $servicesParNom[$svc['name']] = $id;
                $ctx->serviceItemIds[] = $id;
            }
        }

        // 5. Formules tarifaires (room_packages)
        if ($this->tableExists('room_packages')) {
            foreach ($h['room_packages'] ?? [] as $rang => $pkg) {
                $avant = $this->findId('room_packages', ['name' => $pkg['name']])
                    ?? (! empty($pkg['code']) ? $this->findId('room_packages', ['code' => $pkg['code']]) : null);

                if ($avant !== null) {
                    $ctx->roomPackageIds[] = $avant;
                    continue;
                }

                $serviceIds = array_values(array_filter(array_map(
                    fn (string $nom) => $servicesParNom[$nom] ?? null,
                    $pkg['services'] ?? []
                )));

                $remiseType = $pkg['room_discount_type'] ?? 'none';
                $remiseVal = (int) ($pkg['room_discount_value'] ?? 0);
                if ($remiseType === 'amount') {
                    $remiseVal *= 100;
                }

                $pkgId = $this->insert('room_packages', array_merge([
                    'name' => $pkg['name'],
                    'code' => $pkg['code'] ?? null,
                    'description' => $pkg['description'] ?? null,
                    'meals' => $this->json($pkg['meals'] ?? []),
                    'service_item_ids' => $this->json($serviceIds),
                    'pricing_mode' => $pkg['pricing_mode'] ?? 'per_person_night',
                    'price' => $rng->roundFcfa((float) $pkg['price'] * $priceFactor) * 100,
                    'room_discount_type' => $remiseType,
                    'room_discount_value' => $remiseVal,
                    'room_type_ids' => $this->json([]),
                    'sort_order' => $rang,
                    'is_active' => true,
                ], $this->timestamps()));

                $ctx->roomPackageIds[] = $pkgId;
                $crees++;
            }
        }

        // 6. Fiches de coûts par catégorie (room_cost_sheets + room_cost_items)
        if ($this->tableExists('room_cost_sheets') && $this->tableExists('room_cost_items')) {
            foreach ($h['room_cost_sheets'] ?? [] as $code => $sheet) {
                $rtId = $categories[$code] ?? null;
                if ($rtId === null || $this->findId('room_cost_sheets', ['room_type_id' => $rtId]) !== null) {
                    continue;
                }

                $sheetId = $this->insert('room_cost_sheets', array_merge([
                    'room_type_id' => $rtId,
                    'reference_occupants' => $sheet['reference_occupants'] ?? 2,
                    'avg_length_of_stay' => $sheet['avg_length_of_stay'] ?? 2.0,
                    'fixed_cost_per_night' => (int) ($sheet['fixed_cost_per_night'] ?? 0) * 100,
                    'notes' => $sheet['notes'] ?? null,
                ], $this->timestamps()));
                $crees++;

                foreach ($sheet['items'] ?? [] as $itemRang => $item) {
                    $this->insert('room_cost_items', array_merge([
                        'room_type_id' => $rtId,
                        'category' => $item['category'],
                        'label' => $item['label'],
                        'basis' => $item['basis'],
                        'quantity' => $item['quantity'],
                        'unit_cost' => (int) $item['unit_cost'] * 100,
                        'sort_order' => $itemRang,
                        'is_active' => true,
                    ], $this->timestamps()));
                    $crees++;
                }
            }
        }

        // 7. Salles de fêtes polyvalentes (spaces sans point_of_sale_id)
        $eventHallsCount = (int) ($ctx->config['event_halls_count'] ?? 0);
        if ($eventHallsCount > 0 && $this->tableExists('spaces')) {
            $hallNames = ['Salle des Fêtes Prestige', 'Grand Salon Émeraude', 'Pavillon Banquets & Galas', 'Salle Panoramique', 'Auditorium Étoile'];
            for ($e = 1; $e <= $eventHallsCount; $e++) {
                $slug = 'demo-salle-fetes-' . $e;
                $spaceId = $this->findId('spaces', ['slug' => $slug]);
                if ($spaceId === null) {
                    $name = $hallNames[$e - 1] ?? "Salle des Fêtes {$e}";
                    $spaceId = $this->insert('spaces', array_merge([
                        'name' => $name,
                        'slug' => $slug,
                        'capacity' => 120 + ($e * 60),
                        'point_of_sale_id' => null,
                        'is_active' => true,
                        'sort_order' => 50 + $e,
                    ], $this->timestamps()));
                    $crees++;
                }
                $ctx->eventSpaceIds[] = $spaceId;
            }
        }

        return $crees;
    }
}
