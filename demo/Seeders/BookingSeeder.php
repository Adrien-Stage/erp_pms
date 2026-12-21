<?php

namespace Demo\Seeders;

use Carbon\CarbonImmutable;
use Demo\Registre;

/**
 * Réservations multi-mois (du start_date à aujourd'hui) et scénarios J0/J+1..J+7,
 * avec folios, fiches voyageurs, paiements, fidélité et ventes POS réception.
 *
 * Respecte strictement la capacité par chambre et le calendrier anti-chevauchement :
 * aucune chambre n'est jamais réservée deux fois sur une même nuitée.
 * Tous les montants sont en centimes FCFA.
 */
class BookingSeeder extends AbstractModuleSeeder
{
    /** Préfixe reconnaissable : sert de garde d'idempotence et à la purge. */
    public const PREFIXE = 'DEMO-';

    public const CODE_GROUPE = 'DEMO-GRP-0001';

    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Réservations multi-mois, groupe, folios, fidélité & ventes réception';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $rng = $ctx->rng;
        $timeline = $ctx->timeline;

        $clients = $ctx->customerIds !== []
            ? $ctx->customerIds
            : $this->ids('customers', 'notes = ?', [CustomerSeeder::MARQUEUR]);

        $chambresRows = $this->pdo->query(
            'SELECT r.id, r.number, r.room_type_id, rt.code AS type_code, rt.base_price
             FROM rooms r
             JOIN room_types rt ON rt.id = r.room_type_id
             WHERE r.is_active = true
             ORDER BY r.id'
        )->fetchAll(\PDO::FETCH_ASSOC);

        if ($clients === [] || $chambresRows === []) {
            return 0;
        }

        // Pré-marque toutes les réservations actives déjà présentes en base (réelles ou démo)
        $existingActive = $this->pdo->query(
            "SELECT room_id, check_in, check_out FROM bookings
             WHERE status IN ('pending', 'confirmed', 'checked_in', 'checked_out', 'completed')"
        )->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($existingActive as $eb) {
            if ($eb['room_id'] && $eb['check_in'] && $eb['check_out']) {
                $timeline->markOccupied((int) $eb['room_id'], (string) $eb['check_in'], (string) $eb['check_out']);
            }
        }

        $roomsById = [];
        $roomsByCode = [];
        foreach ($chambresRows as $r) {
            $item = [
                'id' => (int) $r['id'],
                'number' => (string) $r['number'],
                'room_type_id' => (int) $r['room_type_id'],
                'type_code' => (string) $r['type_code'],
                'price_cents' => (int) $r['base_price'],
            ];
            $roomsById[$item['id']] = $item;
            $roomsByCode[$item['type_code']][] = $item;
        }
        $allRooms = array_values($roomsById);

        $operateur = $this->userIdByEmail('aurelie.nkoulou@' . StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $chefRec = $this->userIdByEmail('patrick.tchinda@' . StaffSeeder::DOMAINE) ?? $operateur;
        $sources = ['direct', 'phone', 'walk_in', 'email', 'ota_bookingcom'];
        if ($ctx->hasModule('website')) {
            $sources[] = 'website';
        }
        $methodes = ['cash', 'orange_money', 'mtn_momo', 'stripe', 'bank_transfer'];
        $formules = $this->formulesParCode();
        $partenaires = $this->assurerPartenaires();
        $partenaireLittoralId = $partenaires['Groupe Hôtelier Littoral'] ?? null;
        $groupeId = $this->assurerGroupe($clients[min(2, count($clients) - 1)]);
        $serviceItems = $this->loadServiceItems();

        $crees = 0;
        $seq = $this->nextDemoBookingSequence();
        $edgeRate = $ctx->edgeRate();
        $hasWebsite = $ctx->hasModule('website');
        $todayStr = $timeline->today->toDateString();

        // ── 1. Scénarios opérationnels J0 / J+1..J+7 ──────────────────────────
        $liveSpecs = $this->buildLiveScenarios($allRooms, $roomsByCode, $timeline->today, $hasWebsite);
        foreach ($liveSpecs as $specIdx => $spec) {
            $numero = self::PREFIXE . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
            if ($this->findId('bookings', ['booking_number' => $numero]) !== null) {
                continue;
            }
            $room = $spec['room'];
            $checkInDate = CarbonImmutable::parse($spec['arrivee']);
            $blocks = in_array($spec['statut'], ['confirmed', 'checked_in', 'pending'], true);
            if ($blocks && ! $timeline->tryReserveRoom($room['id'], $checkInDate, $spec['nuits'])) {
                continue;
            }

            $clientId = $clients[$spec['client_idx'] % count($clients)];
            $crees += $this->createSingleBooking(
                numero: $numero,
                room: $room,
                clientId: $clientId,
                arrivee: $spec['arrivee'],
                depart: $spec['depart'],
                nuits: $spec['nuits'],
                statut: $spec['statut'],
                adults: $spec['adults'],
                children: $spec['children'],
                otp: $spec['otp'],
                createdAt: $timeline->today->subDays($spec['recul'])->format('Y-m-d 10:00:00'),
                source: $spec['source'] ?? $rng->pick($sources),
                paidRatio: $spec['paid_ratio'] ?? null,
                packageSpec: ! empty($spec['package_code']) ? ($formules[$spec['package_code']] ?? null) : null,
                partnerId: ! empty($spec['with_partner']) ? $partenaireLittoralId : null,
                groupeId: ! empty($spec['in_group']) ? $groupeId : null,
                notes: $spec['notes'],
                serviceItems: $serviceItems,
                operateur: $operateur,
                chefRec: $chefRec,
                method: $rng->pick($methodes),
                rng: $rng,
                ctx: $ctx,
                withLoyalty: true
            );
        }

        // ── 2. Historique mensuel réaliste du start_date à hier ────────────────
        $yesterday = $timeline->today->subDay();
        if ($timeline->start->lessThanOrEqualTo($yesterday)) {
            $targetOcc = max(0.10, min(0.95, ((int) ($ctx->config['target_occupancy'] ?? 65)) / 100.0));
            $maxTotalNights = count($allRooms) * max(1, (int) $timeline->start->diffInDays($yesterday) + 1);
            $maxSeedableBookings = 1500; // plafond de performance & mémoire par run

            foreach ($timeline->months() as $monthInfo) {
                $mStart = $monthInfo['start'];
                $mEnd = $monthInfo['end']->greaterThan($yesterday) ? $yesterday : $monthInfo['end'];
                if ($mStart->greaterThan($mEnd)) {
                    continue;
                }

                $daysInSlice = (int) $mStart->diffInDays($mEnd) + 1;
                $monthTargetNights = (int) round(count($allRooms) * $daysInSlice * $targetOcc * $monthInfo['factor']);
                $monthNightsPlaced = 0;

                // Itère sur chaque jour du mois avec un nombre d'arrivées pondéré
                $attempts = 0;
                $maxAttempts = max(20, $monthTargetNights * 3);

                while ($monthNightsPlaced < $monthTargetNights && $attempts < $maxAttempts && count($ctx->bookings) < $maxSeedableBookings) {
                    $attempts++;
                    $offsetDay = $rng->int(0, $daysInSlice - 1);
                    $arrival = $mStart->addDays($offsetDay);

                    // Filtre jour de semaine / week-end via probabilité
                    $factor = $timeline->dayFactor($arrival);
                    if ($factor < 1.0 && ! $rng->chance($factor / 1.15)) {
                        continue;
                    }

                    // Ne déborde pas dans le présent occupé par les scénarios J0 sans contrôle
                    $maxStayPossible = max(1, min(5, (int) $arrival->diffInDays($yesterday) + 1));
                    $nights = $rng->pickWeighted([
                        1 => 25,
                        2 => 38,
                        3 => 22,
                        4 => 10,
                        5 => 5,
                    ]);
                    $nights = min($nights, $maxStayPossible);
                    $depart = $arrival->addDays($nights);

                    // Tirage aléatoire d'une chambre libre sur tout le séjour
                    $shuffledIndexes = array_keys($allRooms);
                    $startOffset = $rng->int(0, count($allRooms) - 1);
                    $chosenRoom = null;
                    for ($rOffset = 0; $rOffset < count($allRooms); $rOffset++) {
                        $candidate = $allRooms[($startOffset + $rOffset) % count($allRooms)];
                        if ($timeline->tryReserveRoom($candidate['id'], $arrival, $nights)) {
                            $chosenRoom = $candidate;
                            break;
                        }
                    }

                    if ($chosenRoom === null) {
                        continue;
                    }

                    // Répartition naturelle des statuts passés : majoritairement completed + cas limites cancelled / no_show / impayé
                    $status = 'completed';
                    $paidRatio = 1.0;
                    if ($rng->chance($edgeRate * 0.45)) {
                        $status = 'cancelled';
                        $paidRatio = 0.0;
                    } elseif ($rng->chance($edgeRate * 0.25)) {
                        $status = 'no_show';
                        $paidRatio = $rng->chance(0.5) ? 0.30 : 0.0;
                    } elseif ($rng->chance($edgeRate * 0.35)) {
                        // Séjour terminé avec solde partiellement impayé (compte client 411000)
                        $paidRatio = $rng->int(30, 80) / 100.0;
                    }

                    $numero = self::PREFIXE . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                    $clientId = $rng->pick($clients);
                    $pkgSpec = ($formules !== [] && $rng->chance(0.28)) ? $rng->pick(array_values($formules)) : null;
                    $partnerId = ($partenaireLittoralId !== null && $rng->chance(0.15)) ? $partenaireLittoralId : null;
                    $createdDaysBefore = $rng->int(1, 14);
                    $createdAt = $arrival->subDays($createdDaysBefore)->format('Y-m-d 11:00:00');
                    $otp = (string) $rng->int(100000, 999999);

                    $crees += $this->createSingleBooking(
                        numero: $numero,
                        room: $chosenRoom,
                        clientId: $clientId,
                        arrivee: $arrival->toDateString(),
                        depart: $depart->toDateString(),
                        nuits: $nights,
                        statut: $status,
                        adults: $rng->pick([1, 1, 2, 2, 2]),
                        children: $rng->chance(0.18) ? $rng->int(1, 2) : 0,
                        otp: $otp,
                        createdAt: $createdAt,
                        source: $rng->pick($sources),
                        paidRatio: $paidRatio,
                        packageSpec: $pkgSpec,
                        partnerId: $partnerId,
                        groupeId: null,
                        notes: $status === 'cancelled'
                            ? 'Séjour annulé (historique mensuel).'
                            : ($status === 'no_show' ? 'Client ne s’est pas présenté (historique).' : "Séjour historique ({$monthInfo['label']})."),
                        serviceItems: $serviceItems,
                        operateur: $operateur,
                        chefRec: $chefRec,
                        method: $rng->pick($methodes),
                        rng: $rng,
                        ctx: $ctx,
                        withLoyalty: $status === 'completed'
                    );

                    if ($status === 'completed') {
                        $monthNightsPlaced += $nights;
                    }
                    if ($timeline->occupiedNightsCount() >= $maxTotalNights) {
                        break;
                    }
                }
            }
        }

        // ── 3. Ventes directes Réception (POS Réception) ───────────────────────
        $crees += $this->seedReceptionSales($ctx, $serviceItems, $clients, $operateur);

        // Synchronise les totaux du groupe et des clients
        $this->synchroniserGroupe($groupeId);
        $this->synchroniserClientsDemo();

        return $crees;
    }

    /**
     * Crée un dossier réservation complet : booking + folio_items + guest + payment + loyauté.
     */
    private function createSingleBooking(
        string $numero,
        array $room,
        int $clientId,
        string $arrivee,
        string $depart,
        int $nuits,
        string $statut,
        int $adults,
        int $children,
        string $otp,
        string $createdAt,
        string $source,
        ?float $paidRatio,
        ?array $packageSpec,
        ?int $partnerId,
        ?int $groupeId,
        string $notes,
        array $serviceItems,
        ?int $operateur,
        ?int $chefRec,
        string $method,
        \Demo\Support\DemoRandom $rng,
        \Demo\Support\DemoContext $ctx,
        bool $withLoyalty = true,
    ): int {
        $crees = 0;
        $prixNuit = (int) $room['price_cents'];
        $montantHeberg = $prixNuit * $nuits;

        $roomPackageId = null;
        $packageAmount = 0;
        $packageLabel = null;
        $remiseMontant = 0;
        $remiseLibelles = [];

        if ($packageSpec !== null) {
            $roomPackageId = (int) $packageSpec['id'];
            $occupants = max(1, $adults + $children);
            $packageAmount = $packageSpec['pricing_mode'] === 'per_stay'
                ? (int) $packageSpec['price']
                : (int) $packageSpec['price'] * $nuits * $occupants;
            $packageLabel = $packageSpec['name'];

            if (($packageSpec['room_discount_type'] ?? 'none') === 'percent' && (int) ($packageSpec['room_discount_value'] ?? 0) > 0) {
                $remisePkg = (int) round($montantHeberg * ((int) $packageSpec['room_discount_value']) / 100);
                $remiseMontant += $remisePkg;
                $remiseLibelles[] = ["Formule — {$packageSpec['name']}", $remisePkg];
            }
        }

        if ($partnerId !== null) {
            $remisePart = (int) round($montantHeberg * 0.15);
            $remiseMontant += $remisePart;
            $remiseLibelles[] = ['Remise partenaire conventionné', $remisePart];
        }

        $remiseMontant = min($remiseMontant, $montantHeberg);

        // Prestation annexe aléatoire sur une partie des séjours
        $extraSvc = ($serviceItems !== [] && ! in_array($statut, ['cancelled', 'no_show'], true) && $rng->chance(0.40))
            ? $rng->pick($serviceItems)
            : null;
        $extrasAmount = $extraSvc !== null ? (int) $extraSvc['price'] : 0;

        $total = max(0, $montantHeberg + $packageAmount + $extrasAmount - $remiseMontant);
        $acompteAttendu = (int) round($total * 0.30);

        if ($paidRatio !== null) {
            $paye = (int) round($total * max(0.0, min(1.0, $paidRatio)));
        } else {
            $paye = match ($statut) {
                'completed', 'checked_out' => $total,
                'checked_in' => (int) round($total * 0.50),
                'confirmed' => $acompteAttendu,
                default => 0,
            };
        }
        $reste = max(0, $total - $paye);

        $actualCheckIn = in_array($statut, ['checked_in', 'checked_out', 'completed'], true)
            ? $arrivee . ' 14:15:00'
            : null;
        $actualCheckOut = in_array($statut, ['checked_out', 'completed'], true)
            ? $depart . ' 11:30:00'
            : null;

        $bookingId = $this->insert('bookings', array_merge([
            'room_id' => $room['id'],
            'customer_id' => $clientId,
            'group_booking_id' => $groupeId,
            'partner_organization_id' => $partnerId,
            'room_package_id' => $roomPackageId,
            'booking_number' => $numero,
            'status' => $statut,
            'check_in' => $arrivee,
            'check_in_time' => '14:00',
            'check_out' => $depart,
            'actual_check_in' => $actualCheckIn,
            'actual_check_out' => $actualCheckOut,
            'adults_count' => $adults,
            'children_count' => $children,
            'total_nights' => $nuits,
            'price_per_night' => $prixNuit,
            'total_room_amount' => $montantHeberg,
            'extras_amount' => $extrasAmount,
            'package_amount' => $packageAmount,
            'tax_amount' => 0,
            'discount_amount' => $remiseMontant,
            'total_amount' => $total,
            'deposit_amount' => $acompteAttendu,
            'paid_amount' => $paye,
            'balance_due' => $reste,
            'source' => $source,
            'checkin_code' => $otp,
            'checkin_attempts' => 0,
            'code_recipient' => 'customer',
            'created_by' => $operateur,
            'checked_in_by' => $actualCheckIn !== null ? $operateur : null,
            'checked_out_by' => $actualCheckOut !== null ? $chefRec : null,
            'cancelled_at' => $statut === 'cancelled' ? $arrivee . ' 09:00:00' : null,
            'cancellation_reason' => $statut === 'cancelled' ? 'Empêchement du voyageur' : null,
            'notes' => $notes,
        ], $this->timestamps($createdAt)));
        $crees++;

        $ctx->bookings[] = [
            'id' => $bookingId,
            'booking_number' => $numero,
            'customer_id' => $clientId,
            'room_id' => $room['id'],
            'check_in' => $arrivee,
            'check_out' => $depart,
            'status' => $statut,
            'total_amount' => $total,
            'paid_amount' => $paye,
            'nights' => $nuits,
        ];

        // Ligne folio hébergement
        $this->insert('folio_items', array_merge([
            'booking_id' => $bookingId,
            'customer_id' => $clientId,
            'type' => 'room',
            'description' => "Hébergement {$nuits} nuit(s) — Chambre {$room['number']}",
            'quantity' => $nuits,
            'unit_price' => $prixNuit,
            'total_price' => $montantHeberg,
            'is_complimentary' => false,
            'earns_points' => true,
            'recorded_by' => $operateur,
            'occurred_at' => $arrivee . ' 14:00:00',
        ], $this->timestamps($createdAt)));
        $crees++;

        if ($packageAmount > 0 && $packageLabel !== null) {
            $this->insert('folio_items', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => $clientId,
                'type' => 'other',
                'description' => "Formule — {$packageLabel}",
                'quantity' => 1,
                'unit_price' => $packageAmount,
                'total_price' => $packageAmount,
                'is_complimentary' => false,
                'earns_points' => true,
                'recorded_by' => $operateur,
                'occurred_at' => $arrivee . ' 14:00:00',
            ], $this->timestamps($createdAt)));
            $crees++;
        }

        foreach ($remiseLibelles as [$labelRemise, $montantRem]) {
            $this->insert('folio_items', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => $clientId,
                'type' => 'discount',
                'description' => $labelRemise,
                'quantity' => 1,
                'unit_price' => -$montantRem,
                'total_price' => -$montantRem,
                'is_complimentary' => false,
                'earns_points' => false,
                'recorded_by' => $operateur,
                'occurred_at' => $arrivee . ' 14:00:00',
            ], $this->timestamps($createdAt)));
            $crees++;
        }

        if ($extraSvc !== null) {
            $this->insert('folio_items', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => $clientId,
                'type' => $extraSvc['category'] ?? 'service',
                'description' => $extraSvc['name'],
                'quantity' => 1,
                'unit_price' => (int) $extraSvc['price'],
                'total_price' => (int) $extraSvc['price'],
                'is_complimentary' => false,
                'earns_points' => true,
                'recorded_by' => $operateur,
                'occurred_at' => $arrivee . ' 19:00:00',
            ], $this->timestamps($createdAt)));
            $crees++;
        }

        // Fiche voyageur
        if ($actualCheckIn !== null && $this->tableExists('guests')) {
            $crees += $this->creerGuestPrincipal($bookingId, $clientId, $operateur, $actualCheckIn);
        }

        // Paiement
        if ($paye > 0) {
            $origine = in_array($statut, ['completed', 'checked_out'], true)
                ? 'check_out'
                : ($groupeId !== null ? 'groupe' : 'acompte_reservation');
            $paidAt = $actualCheckOut ?? ($arrivee . ' 14:30:00');

            $this->insert('payments', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => $clientId,
                'partner_organization_id' => $partnerId,
                'amount' => $paye,
                'currency' => 'XAF',
                'method' => $method,
                'status' => 'completed',
                'purpose' => 'settlement',
                'payment_origin' => $origine,
                'reference' => 'PAY-' . $numero,
                'external_reference' => $method === 'cash' ? 'Espèces' : strtoupper($method) . '-' . substr($numero, -4),
                'paid_at' => $paidAt,
                'processed_by' => $operateur,
                'notes' => '[demo] Règlement de démonstration',
            ], $this->timestamps($paidAt)));
            $crees++;
        }

        // Transactions fidélité
        if ($withLoyalty && $statut === 'completed' && $paye > 0 && $this->tableExists('loyalty_transactions')) {
            $points = max(10, intdiv($paye, 100000)); // 1 point par 1 000 FCFA
            $this->insert('loyalty_transactions', array_merge([
                'customer_id' => $clientId,
                'booking_id' => $bookingId,
                'points' => $points,
                'type' => 'earned',
                'description' => "Points séjour {$numero}",
                'balance_after' => $points,
            ], $this->timestamps($actualCheckOut ?? $createdAt)));
            $crees++;
        }

        return $crees;
    }

    /**
     * Construit les scénarios J0 / J+1..J+7 en s'adaptant aux chambres réellement créées.
     *
     * @return list<array<string, mixed>>
     */
    private function buildLiveScenarios(array $allRooms, array $roomsByCode, CarbonImmutable $today, bool $hasWebsite): array
    {
        $pickRoom = function (int $idx) use ($allRooms): array {
            return $allRooms[$idx % count($allRooms)];
        };

        $d = fn (int $offset) => $today->addDays($offset)->toDateString();

        $scenarios = [
            // 2 départs AUJOURD'HUI (check_out == J0)
            ['room' => $pickRoom(0), 'client_idx' => 0, 'arrivee' => $d(-2), 'depart' => $d(0), 'nuits' => 2, 'statut' => 'checked_in', 'adults' => 1, 'children' => 0, 'otp' => '410107', 'recul' => 5, 'notes' => 'Départ prévu aujourd\'hui (check-out simple).'],
            ['room' => $pickRoom(1), 'client_idx' => 1, 'arrivee' => $d(-2), 'depart' => $d(0), 'nuits' => 2, 'statut' => 'checked_in', 'adults' => 2, 'children' => 0, 'otp' => '410108', 'recul' => 5, 'notes' => 'Départ prévu aujourd\'hui (relevé mini-bar requis).'],
            // 2 séjours en cours (J-1 -> J+1 / J+2)
            ['room' => $pickRoom(2), 'client_idx' => 2, 'arrivee' => $d(-1), 'depart' => $d(1), 'nuits' => 2, 'statut' => 'checked_in', 'adults' => 2, 'children' => 0, 'otp' => '410109', 'recul' => 4, 'package_code' => 'DP', 'notes' => 'Séjour en cours avec Formule Demi-Pension.'],
            ['room' => ($roomsByCode['SPRES'][0] ?? $roomsByCode['SJR'][0] ?? $pickRoom(3)), 'client_idx' => 3, 'arrivee' => $d(-1), 'depart' => $d(2), 'nuits' => 3, 'statut' => 'checked_in', 'adults' => 2, 'children' => 0, 'otp' => '410110', 'recul' => 4, 'notes' => 'Suite occupée (imputations POS & mini-bar).'],
            // 3 arrivées confirmées AUJOURD'HUI avec OTP déterministe
            ['room' => $pickRoom(4), 'client_idx' => 4, 'arrivee' => $d(0), 'depart' => $d(2), 'nuits' => 2, 'statut' => 'confirmed', 'adults' => 2, 'children' => 0, 'otp' => '410201', 'recul' => 3, 'paid_ratio' => 0.30, 'notes' => 'Arrivée du jour (chambre à inspecter avant check-in).'],
            ['room' => $pickRoom(5), 'client_idx' => 5, 'arrivee' => $d(0), 'depart' => $d(3), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 1, 'children' => 0, 'otp' => '410202', 'recul' => 3, 'paid_ratio' => 0.50, 'notes' => 'Arrivée du jour — chambre prête (OTP 410202).'],
            ['room' => $pickRoom(6), 'client_idx' => 6, 'arrivee' => $d(0), 'depart' => $d(2), 'nuits' => 2, 'statut' => 'confirmed', 'adults' => 2, 'children' => 0, 'otp' => '410203', 'recul' => 4, 'paid_ratio' => 0.30, 'with_partner' => true, 'notes' => 'Client VIP avec convention partenaire (-15 %).'],
            // 3 arrivées de groupe à J+1
            ['room' => $pickRoom(7), 'client_idx' => 7, 'arrivee' => $d(1), 'depart' => $d(4), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 1, 'children' => 0, 'otp' => '410204', 'recul' => 6, 'paid_ratio' => 0.30, 'in_group' => true, 'source' => 'email', 'notes' => 'Membre 1 du groupe Séminaire Banque Atlantique Douala.'],
            ['room' => $pickRoom(8), 'client_idx' => 8, 'arrivee' => $d(1), 'depart' => $d(4), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 1, 'children' => 0, 'otp' => '410205', 'recul' => 6, 'paid_ratio' => 0.30, 'in_group' => true, 'source' => 'email', 'notes' => 'Membre 2 du groupe Séminaire Banque Atlantique Douala.'],
            ['room' => $pickRoom(9), 'client_idx' => 9, 'arrivee' => $d(1), 'depart' => $d(4), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 2, 'children' => 0, 'otp' => '410206', 'recul' => 6, 'paid_ratio' => 0.30, 'in_group' => true, 'source' => 'email', 'notes' => 'Membre 3 du groupe Séminaire Banque Atlantique Douala.'],
            // 2 réservations à venir J+5 / J+7
            ['room' => $pickRoom(10), 'client_idx' => 10, 'arrivee' => $d(5), 'depart' => $d(8), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 2, 'children' => 1, 'otp' => '410208', 'recul' => 2, 'paid_ratio' => 0.30, 'notes' => 'Réservation confirmée à J+5.'],
            ['room' => $pickRoom(11), 'client_idx' => 11, 'arrivee' => $d(7), 'depart' => $d(10), 'nuits' => 3, 'statut' => 'confirmed', 'adults' => 1, 'children' => 0, 'otp' => '410209', 'recul' => 2, 'paid_ratio' => 0.30, 'notes' => 'Réservation confirmée à J+7.'],
        ];

        if ($hasWebsite) {
            $scenarios[] = [
                'room' => $pickRoom(min(12, count($allRooms) - 1)),
                'client_idx' => 12,
                'arrivee' => $d(0),
                'depart' => $d(2),
                'nuits' => 2,
                'statut' => 'pending',
                'adults' => 2,
                'children' => 0,
                'otp' => '410207',
                'recul' => 1,
                'paid_ratio' => 0.0,
                'source' => 'website',
                'notes' => 'Demande reçue via le site web en attente de confirmation.',
            ];
        }

        return $scenarios;
    }

    /**
     * Crée des ventes directes à la réception (transferts aéroport, spa, blanchisserie) sur chaque mois.
     */
    private function seedReceptionSales(\Demo\Support\DemoContext $ctx, array $serviceItems, array $clients, ?int $operateur): int
    {
        if (! $this->tableExists('reception_sales') || ! $this->tableExists('reception_sale_items') || $serviceItems === [] || $operateur === null) {
            return 0;
        }

        $crees = 0;
        $rng = $ctx->rng;
        $seq = 1;
        $checkedInBookings = array_values(array_filter($ctx->bookings, fn ($b) => $b['status'] === 'checked_in'));

        foreach ($ctx->timeline->months() as $monthInfo) {
            $nbSales = max(1, (int) round(($monthInfo['days'] / 10) * max(1, $ctx->totalRoomsConfigured() / 15)));
            $nbSales = min(12, $nbSales);

            for ($s = 0; $s < $nbSales; $s++) {
                $ref = 'DEMO-RS-' . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                if ($this->findId('reception_sales', ['sale_number' => $ref]) !== null) {
                    continue;
                }

                $svc = $rng->pick($serviceItems);
                $qty = $rng->int(1, 2);
                $unitPrice = (int) $svc['price'];
                $totalPrice = $unitPrice * $qty;
                $clientId = $rng->pick($clients);
                $date = $monthInfo['start']->addDays($rng->int(0, max(0, $monthInfo['days'] - 1)));
                $paidAt = $date->format('Y-m-d ') . sprintf('%02d:15:00', $rng->int(9, 20));
                $useRoomCharge = $checkedInBookings !== [] && $date->isSameDay($ctx->timeline->today) && $rng->chance(0.35);
                $linkedBooking = $useRoomCharge ? $rng->pick($checkedInBookings) : null;
                $method = $linkedBooking ? 'room_charge' : $rng->pick(['cash', 'orange_money', 'mtn_momo', 'card']);

                $saleId = $this->insert('reception_sales', array_merge([
                    'sale_number' => $ref,
                    'user_id' => $operateur,
                    'customer_id' => $linkedBooking ? $linkedBooking['customer_id'] : $clientId,
                    'customer_name' => 'Client Réception',
                    'booking_id' => $linkedBooking['id'] ?? null,
                    'payment_type' => $linkedBooking ? 'room_charge' : 'immediate',
                    'payment_method' => $method,
                    'payment_status' => $linkedBooking ? 'charged_to_room' : 'paid',
                    'subtotal' => $totalPrice,
                    'tax_amount' => 0,
                    'total_amount' => $totalPrice,
                    'paid_at' => $paidAt,
                    'notes' => '[demo] Vente directe réception',
                ], $this->timestamps($paidAt)));
                $crees++;

                $this->insert('reception_sale_items', array_merge([
                    'reception_sale_id' => $saleId,
                    'service_item_id' => (int) $svc['id'],
                    'category' => $svc['category'] ?? 'other',
                    'name' => $svc['name'],
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'total_price' => $totalPrice,
                ], $this->timestamps($paidAt)));
                $crees++;
            }
        }

        return $crees;
    }

    private function nextDemoBookingSequence(): int
    {
        $max = 0;
        $rows = $this->pdo->query("SELECT booking_number FROM bookings WHERE booking_number LIKE 'DEMO-%'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($rows as $num) {
            if (preg_match('/^DEMO-(\d+)$/', (string) $num, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $max + 1;
    }

    private function loadServiceItems(): array
    {
        if (! $this->tableExists('service_items')) {
            return [];
        }

        return $this->pdo->query('SELECT id, category, name, price FROM service_items WHERE is_active = true ORDER BY id')
            ->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, array<string, mixed>> */
    private function formulesParCode(): array
    {
        if (! $this->tableExists('room_packages')) {
            return [];
        }

        $parCode = [];
        foreach ($this->pdo->query('SELECT id, code, name, pricing_mode, price, room_discount_type, room_discount_value FROM room_packages WHERE code IS NOT NULL')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $parCode[(string) $row['code']] = $row;
        }

        return $parCode;
    }

    /** @return array<string, int> nom => id */
    private function assurerPartenaires(): array
    {
        if (! $this->tableExists('partner_organizations')) {
            return [];
        }

        $parNom = [];
        foreach ($this->data['operations']['partner_organizations'] ?? [] as $rang => $p) {
            $parNom[$p['name']] = $this->insertOnce(
                'partner_organizations',
                ['name' => $p['name']],
                array_merge([
                    'code' => 'DEMO-P' . str_pad((string) ($rang + 1), 3, '0', STR_PAD_LEFT),
                    'type' => $p['type'],
                    'contact_name' => $p['contact'],
                    'contact_phone' => $p['phone'],
                    'valid_from' => $this->date(-180),
                    'valid_until' => $this->date(185),
                    'is_active' => true,
                    'has_convention' => true,
                    'room_discount_type' => 'percent',
                    'room_discount_value' => $p['discount'],
                    'restaurant_discount_percent' => max(0, $p['discount'] - 5),
                    'shop_discount_percent' => max(0, $p['discount'] - 5),
                    'notes' => '[demo] Convention de démonstration',
                ], $this->timestamps())
            );
        }

        return $parNom;
    }

    private function assurerGroupe(int $contactCustomerId): ?int
    {
        if (! $this->tableExists('group_bookings')) {
            return null;
        }

        return $this->insertOnce(
            'group_bookings',
            ['group_code' => self::CODE_GROUPE],
            array_merge([
                'contact_customer_id' => $contactCustomerId,
                'booker_id'              => null,
                'group_name' => 'Séminaire Banque Atlantique Douala',
                'event_type' => 'corporate',
                'start_date' => $this->date(1),
                'end_date' => $this->date(4),
                'total_deposit_required' => 0,
                'total_deposit_paid' => 0,
                'status' => 'confirmed',
                'rooming_list_sent' => false,
                'notes' => '[demo] Séjour de groupe de démonstration',
            ], $this->timestamps($this->jours(-6)))
        );
    }

    private function synchroniserGroupe(?int $groupeId): void
    {
        if ($groupeId === null || ! $this->tableExists('group_bookings')) {
            return;
        }

        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(deposit_amount), 0) AS req, COALESCE(SUM(paid_amount), 0) AS paid
             FROM bookings WHERE group_booking_id = ?'
        );
        $stmt->execute([$groupeId]);
        $totaux = $stmt->fetch(\PDO::FETCH_ASSOC);

        if ($totaux) {
            $this->pdo->prepare(
                'UPDATE group_bookings SET total_deposit_required = ?, total_deposit_paid = ? WHERE id = ?'
            )->execute([(int) $totaux['req'], (int) $totaux['paid'], $groupeId]);
        }
    }

    private function creerGuestPrincipal(int $bookingId, int $customerId, ?int $operateur, string $checkedInAt): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT first_name, last_name, nationality, id_document_type, id_document_number, phone, email
             FROM customers WHERE id = ?'
        );
        $stmt->execute([$customerId]);
        $c = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (! $c) {
            return 0;
        }

        $this->insert('guests', array_merge([
            'booking_id' => $bookingId,
            'customer_id' => $customerId,
            'first_name' => $c['first_name'],
            'last_name' => $c['last_name'],
            'nationality' => $c['nationality'],
            'id_document_type' => $c['id_document_type'],
            'id_document_number' => $c['id_document_number'],
            'phone' => $c['phone'],
            'email' => $c['email'],
            'checked_in_at' => $checkedInAt,
            'checked_in_by' => $operateur,
            'is_primary_guest' => true,
        ], $this->timestamps($checkedInAt)));

        return 1;
    }

    private function synchroniserClientsDemo(): void
    {
        $this->pdo->prepare(
            "UPDATE customers
             SET total_nights_stayed = COALESCE((
                    SELECT SUM(b.total_nights) FROM bookings b
                    WHERE b.customer_id = customers.id AND b.status IN ('checked_in', 'checked_out', 'completed')
                 ), 0),
                 total_spent = COALESCE((
                    SELECT SUM(b.paid_amount) FROM bookings b
                    WHERE b.customer_id = customers.id AND b.status IN ('checked_in', 'checked_out', 'completed')
                 ), 0)
             WHERE notes = ?"
        )->execute([CustomerSeeder::MARQUEUR]);
    }
}
