<?php

namespace Demo\Seeders;

use Demo\Registre;
use Demo\Support\DemoContext;

/**
 * Ménage, gouvernance des chambres et mini-bars (module housekeeping) :
 * - Équipes de ménage, affectation des femmes de chambre & responsables
 * - Historique d'affectations multi-mois aligné avec les check-outs + état J0
 * - Articles mini-bar, dotations par catégorie, stock mini-bar chambres, relevés & réassorts
 */
class HousekeepingSeeder extends AbstractModuleSeeder
{
    public const REPERE_MENAGE = '[demo] Affectation de démonstration';

    public function module(): ?string
    {
        return 'housekeeping';
    }

    public function label(): string
    {
        return 'Étages, gouvernance, ménage et mini-bars';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $o = $this->data['operations'] ?? [];
        $crees = 0;

        // 1. Équipes & affectation du personnel
        $equipes = [];
        if ($this->tableExists('housekeeping_teams')) {
            foreach ($o['housekeeping_teams'] ?? [] as $equipe) {
                $leaderId = ! empty($equipe['leader_email'])
                    ? $this->userIdByEmail($equipe['leader_email'], false)
                    : null;
                $avant = $this->findId('housekeeping_teams', ['name' => $equipe['name']]);
                $id = $this->insertOnce(
                    'housekeeping_teams',
                    ['name' => $equipe['name']],
                    array_merge([
                        'code' => $equipe['code'] ?? null,
                        'notes' => $equipe['notes'] ?? null,
                        'leader_id' => $leaderId,
                        'is_active' => true,
                    ], $this->timestamps())
                );
                if ($avant === null) {
                    $crees++;
                } elseif (Registre::contient($this->pdo, 'housekeeping_teams', $id)) {
                    $this->pdo->prepare('UPDATE housekeeping_teams SET leader_id = COALESCE(leader_id, ?) WHERE id = ?')
                        ->execute([$leaderId, $id]);
                }
                $equipes[$equipe['name']] = $id;
            }

            if ($this->tableExists('housekeeping_team_user')) {
                foreach ($this->data['staff']['staff'] ?? [] as $personne) {
                    $uid = $this->userIdByEmail($personne['email'], false);
                    if ($uid === null) {
                        continue;
                    }
                    foreach ($personne['housekeeping_teams'] ?? [] as $eqName) {
                        if (isset($equipes[$eqName])) {
                            $this->insertOnce('housekeeping_team_user', [
                                'housekeeping_team_id' => $equipes[$eqName],
                                'user_id' => $uid,
                            ], $this->timestamps());
                        }
                    }
                }
            }
        }

        // 2. Affectations de ménage (historique + J0) & historique statuts chambres
        if ($this->tableExists('housekeeping_assignments') && $equipes !== []) {
            $chambresRows = $this->pdo->query('SELECT id, number, room_type_id FROM rooms WHERE is_active = true ORDER BY id')
                ->fetchAll(\PDO::FETCH_ASSOC);

            if ($chambresRows !== []) {
                $crees += $this->seedAssignments($ctx, $equipes, $chambresRows);
            }
        }

        // 3. Mini-bar (articles, dotations standards, stocks chambres, contrôles et réassorts)
        $crees += $this->seedMinibars($ctx, $o);

        return $crees;
    }

    private function seedAssignments(DemoContext $ctx, array $equipes, array $chambresRows): int
    {
        $crees = 0;
        $deja = $this->count('housekeeping_assignments', 'notes = ?', [self::REPERE_MENAGE]);
        $teamList = array_values($equipes);
        $hkManager = $this->userIdByEmail('odile.manga@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $maids = array_values(array_filter([
            $this->userIdByEmail('bernadette.atangana@'.StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('rose.eyenga@'.StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('paul.biyong@'.StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('pelagie.mvondo@'.StaffSeeder::DOMAINE, false),
        ]));
        $defaultMaid = $maids[0] ?? $hkManager;

        // A. Affectations J0 (sale, en cours, nettoyée, inspectée)
        if ($deja === 0) {
            $today = $ctx->timeline->today->toDateString();
            $j0Configs = [
                ['status' => 'pending', 'kind' => 'depart', 'room_status' => 'dirty'],
                ['status' => 'in_progress', 'kind' => 'depart', 'room_status' => 'cleaning'],
                ['status' => 'completed', 'kind' => 'recouche', 'room_status' => 'available'],
                ['status' => 'inspected', 'kind' => 'depart', 'room_status' => 'available'],
            ];

            foreach ($j0Configs as $idx => $cfg) {
                $room = $chambresRows[$idx % count($chambresRows)];
                $roomId = (int) $room['id'];
                if ($this->findId('housekeeping_assignments', ['room_id' => $roomId, 'assigned_at' => $today.' 08:00:00']) !== null) {
                    continue;
                }
                $maid = $maids[$idx % max(1, count($maids))] ?? $defaultMaid;
                $teamId = $teamList[$idx % count($teamList)];
                $isDone = in_array($cfg['status'], ['completed', 'inspected'], true);

                $this->insert('housekeeping_assignments', array_merge([
                    'room_id' => $roomId,
                    'housekeeping_team_id' => $teamId,
                    'assigned_by' => $hkManager,
                    'started_by' => $cfg['status'] !== 'pending' ? $maid : null,
                    'inspected_by' => $cfg['status'] === 'inspected' ? $hkManager : null,
                    'status' => $cfg['status'],
                    'kind' => $cfg['kind'],
                    'notes' => self::REPERE_MENAGE,
                    'assigned_at' => $today.' 08:00:00',
                    'started_at' => $cfg['status'] !== 'pending' ? $today.' 08:25:00' : null,
                    'completed_at' => $isDone ? $today.' 09:40:00' : null,
                    'inspected_at' => $cfg['status'] === 'inspected' ? $today.' 10:05:00' : null,
                ], $this->timestamps($today.' 08:00:00')));
                $crees++;

                // Synchronise le statut de la chambre uniquement sur les chambres non occupées en J0
                $this->pdo->prepare(
                    "UPDATE rooms SET status = ? WHERE id = ? AND status = 'available'"
                )->execute([$cfg['room_status'], $roomId]);

                if ($this->tableExists('room_status_histories')) {
                    $this->insert('room_status_histories', array_merge([
                        'room_id' => $roomId,
                        'from_status' => 'available',
                        'to_status' => $cfg['room_status'],
                        'reason' => "Ménage J0 ({$cfg['kind']})",
                        'changed_by' => $hkManager,
                        'changed_at' => $today.' 08:05:00',
                    ], $this->timestamps($today.' 08:05:00')));
                    $crees++;
                }
            }
        }

        // B. Affectations historiques alignées sur les séjours terminés
        $completedBookings = array_values(array_filter($ctx->bookings, fn ($b) => $b['status'] === 'completed'));
        $limitHist = min(120, count($completedBookings));
        for ($i = 0; $i < $limitHist; $i++) {
            $b = $completedBookings[$i];
            $assignedTs = $b['check_out'].' 11:45:00';
            if ($this->findId('housekeeping_assignments', ['room_id' => $b['room_id'], 'assigned_at' => $assignedTs]) !== null) {
                continue;
            }
            $maid = $maids[$i % max(1, count($maids))] ?? $defaultMaid;
            $this->insert('housekeeping_assignments', array_merge([
                'room_id' => $b['room_id'],
                'housekeeping_team_id' => $teamList[$i % count($teamList)],
                'assigned_by' => $hkManager,
                'started_by' => $maid,
                'inspected_by' => $hkManager,
                'status' => 'inspected',
                'kind' => 'depart',
                'notes' => self::REPERE_MENAGE,
                'assigned_at' => $assignedTs,
                'started_at' => $b['check_out'].' 12:00:00',
                'completed_at' => $b['check_out'].' 12:45:00',
                'inspected_at' => $b['check_out'].' 13:05:00',
            ], $this->timestamps($assignedTs)));
            $crees++;
        }

        return $crees;
    }

    private function seedMinibars(DemoContext $ctx, array $o): int
    {
        if (! $this->tableExists('minibar_articles') || empty($o['minibar'])) {
            return 0;
        }
        $crees = 0;
        $stockParNom = [];
        if ($this->tableExists('stock_items')) {
            foreach ($this->pdo->query('SELECT id, name, average_cost FROM stock_items')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
                $stockParNom[$s['name']] = ['id' => (int) $s['id'], 'cost' => (int) $s['average_cost']];
            }
        }

        $articlesParNom = [];
        foreach ($o['minibar']['articles'] ?? [] as $rang => $art) {
            $info = $stockParNom[$art['stock_item']] ?? null;
            if ($info === null) {
                continue;
            }
            $avant = $this->findId('minibar_articles', ['stock_item_id' => $info['id']]);
            $artId = $this->insertOnce('minibar_articles', ['stock_item_id' => $info['id']], array_merge([
                'name' => $art['name'],
                'price' => $ctx->rng->roundFcfa((float) $art['price'] * $ctx->priceFactor()) * 100,
                'is_active' => true,
                'sort_order' => $rang,
            ], $this->timestamps()));
            $articlesParNom[$art['name']] = [
                'id' => $artId,
                'stock_item_id' => $info['id'],
                'cost' => $info['cost'],
                'price' => $ctx->rng->roundFcfa((float) $art['price'] * $ctx->priceFactor()) * 100,
            ];
            if ($avant === null) {
                $crees++;
            }
        }

        $standardsParType = [];
        if ($this->tableExists('minibar_standards')) {
            $typesByCode = $this->pdo->query('SELECT code, id FROM room_types')->fetchAll(\PDO::FETCH_KEY_PAIR);
            foreach ($o['minibar']['standards'] ?? [] as $code => $dotation) {
                $mappedCode = $code === 'SUP' && ! isset($typesByCode['SUP']) ? 'CNF' : $code;
                $rtId = $typesByCode[$mappedCode] ?? null;
                if (! $rtId) {
                    continue;
                }
                foreach ($dotation as $nomArt => $qte) {
                    $art = $articlesParNom[$nomArt] ?? null;
                    if ($art === null) {
                        continue;
                    }
                    $avantStd = $this->findId('minibar_standards', ['room_type_id' => $rtId, 'minibar_article_id' => $art['id']]);
                    $this->insertOnce('minibar_standards', ['room_type_id' => $rtId, 'minibar_article_id' => $art['id']], array_merge([
                        'quantity' => (int) $qte,
                    ], $this->timestamps()));
                    if ($avantStd === null) {
                        $crees++;
                    }
                    $standardsParType[(int) $rtId][] = ['art' => $art, 'name' => $nomArt, 'std' => (int) $qte];
                }
            }
        }

        if ($this->tableExists('room_minibar_lines') && $standardsParType !== []) {
            $chambres = $this->pdo->query('SELECT id, number, room_type_id FROM rooms WHERE is_active = true ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($chambres as $idx => $c) {
                $lignes = $standardsParType[(int) $c['room_type_id']] ?? null;
                if ($lignes === null) {
                    continue;
                }
                foreach ($lignes as $lIdx => $l) {
                    $avantLigne = $this->findId('room_minibar_lines', ['room_id' => (int) $c['id'], 'minibar_article_id' => $l['art']['id']]);
                    $qteReelle = ($idx % 5 === 4 && $lIdx === 0) ? max(0, $l['std'] - 1) : $l['std'];
                    $this->insertOnce('room_minibar_lines', ['room_id' => (int) $c['id'], 'minibar_article_id' => $l['art']['id']], array_merge([
                        'standard_quantity' => $l['std'],
                        'quantity' => $qteReelle,
                        'unit_cost' => $l['art']['cost'],
                    ], $this->timestamps()));
                    if ($avantLigne === null) {
                        $crees++;
                    }
                }
            }
        }

        // Relevés mini-bar & réassorts sur quelques séjours terminés
        if ($this->tableExists('minibar_checks') && $this->tableExists('minibar_check_lines') && $articlesParNom !== []) {
            $completed = array_values(array_filter($ctx->bookings, fn ($b) => $b['status'] === 'completed'));
            $maidId = $this->userIdByEmail('odile.manga@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
            $firstArtName = array_key_first($articlesParNom);
            $art = $articlesParNom[$firstArtName];
            $depotId = $this->tableExists('service_stores')
                ? ($this->pdo->query('SELECT id FROM service_stores ORDER BY id LIMIT 1')->fetchColumn() ?: null)
                : null;

            foreach (array_slice($completed, 0, 8) as $b) {
                $checkedAt = $b['check_out'].' 10:30:00';
                if ($this->findId('minibar_checks', ['booking_id' => $b['id'], 'checked_at' => $checkedAt]) !== null) {
                    continue;
                }
                $checkId = $this->insert('minibar_checks', array_merge([
                    'room_id' => $b['room_id'],
                    'booking_id' => $b['id'],
                    'occasion' => 'depart',
                    'billing' => 'folio',
                    'total_amount' => $art['price'],
                    'user_id' => $maidId,
                    'checked_at' => $checkedAt,
                    'notes' => '[demo] Contrôle mini-bar départ',
                ], $this->timestamps($checkedAt)));
                $crees++;

                $this->insert('minibar_check_lines', array_merge([
                    'minibar_check_id' => $checkId,
                    'minibar_article_id' => $art['id'],
                    'label' => $firstArtName,
                    'quantity_before' => 2,
                    'consumed' => 1,
                    'unit_price' => $art['price'],
                    'total_price' => $art['price'],
                    'unit_cost' => $art['cost'],
                ], $this->timestamps($checkedAt)));
                $crees++;

                if ($depotId && $this->tableExists('minibar_restocks')) {
                    $this->insert('minibar_restocks', array_merge([
                        'room_id' => $b['room_id'],
                        'service_store_id' => (int) $depotId,
                        'booking_id' => $b['id'],
                        'reason' => 'depart',
                        'total_cost' => $art['cost'],
                        'user_id' => $maidId,
                        'restocked_at' => $b['check_out'].' 12:15:00',
                    ], $this->timestamps($b['check_out'].' 12:15:00')));
                    $crees++;
                }
            }
        }

        return $crees;
    }
}
