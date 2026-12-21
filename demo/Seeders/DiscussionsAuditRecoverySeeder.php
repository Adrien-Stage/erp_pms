<?php

namespace Demo\Seeders;

use Demo\Support\DemoContext;

/**
 * Journal d'audit système, discussions internes (uniquement si module discussions
 * actif) et dossier exemple de Reprise des données (conditionnel si les tables
 * recovery_* sont présentes).
 */
class DiscussionsAuditRecoverySeeder extends AbstractModuleSeeder
{
    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Discussions, journal d’audit & reprise des données';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $crees = 0;

        if ($ctx->hasModule('discussions')) {
            $crees += $this->seedDiscussions($ctx);
        }

        $crees += $this->seedAuditLogs($ctx);
        $crees += $this->seedDataRecovery($ctx);

        return $crees;
    }

    private function seedDiscussions(DemoContext $ctx): int
    {
        if (
            ! $this->tableExists('discussion_conversations')
            || ! $this->tableExists('discussion_conversation_user')
            || ! $this->tableExists('discussion_messages')
        ) {
            return 0;
        }

        $crees = 0;
        $patrick = $this->userIdByEmail('patrick.tchinda@'.StaffSeeder::DOMAINE, false);
        $aurelie = $this->userIdByEmail('aurelie.nkoulou@'.StaffSeeder::DOMAINE, false);
        $odile = $this->userIdByEmail('odile.manga@'.StaffSeeder::DOMAINE, false);
        $alain = $this->userIdByEmail('alain.messi@'.StaffSeeder::DOMAINE, false);
        $roger = $this->userIdByEmail('roger.essomba@'.StaffSeeder::DOMAINE, false);
        $serge = $this->userIdByEmail('serge.djomo@'.StaffSeeder::DOMAINE, false);

        $title = $ctx->hasModule('housekeeping')
            ? 'Passation Réception ↔ Housekeeping'
            : 'Coordination Opérationnelle Réception';

        if ($patrick !== null && $aurelie !== null && $this->findId('discussion_conversations', ['title' => $title]) === null) {
            $membres = [$patrick, $aurelie];
            if ($ctx->hasModule('housekeeping') && $odile !== null) {
                $membres[] = $odile;
            }
            if ($ctx->hasModule('technique') && $alain !== null) {
                $membres[] = $alain;
            }
            $membres = array_values(array_unique(array_filter($membres)));
            $quand = $ctx->timeline->today->format('Y-m-d 08:25:00');

            $convId = $this->insert('discussion_conversations', array_merge([
                'title' => $title,
                'is_group' => true,
                'created_by' => $patrick,
            ], $this->timestamps($quand)));
            $crees++;

            foreach ($membres as $uid) {
                $this->insert('discussion_conversation_user', array_merge([
                    'discussion_conversation_id' => $convId,
                    'user_id' => $uid,
                    'is_admin' => $uid === $patrick,
                    'last_read_at' => $uid === $patrick ? $quand : null,
                ], $this->timestamps($quand)));
            }

            $this->insert('discussion_messages', array_merge([
                'conversation_id' => $convId,
                'user_id' => $patrick,
                'body' => 'Bonjour l’équipe : merci de vérifier les arrivées VIP prévues cet après-midi et les statuts en temps réel.',
            ], $this->timestamps($quand)));
            $crees++;
        }

        if ($ctx->hasModule('restaurant') && $roger !== null && $serge !== null && ! $this->existeConversationDirecte($roger, $serge)) {
            $quand = $ctx->timeline->today->format('Y-m-d 07:45:00');
            $convId = $this->insert('discussion_conversations', array_merge([
                'title' => null,
                'is_group' => false,
                'created_by' => $serge,
            ], $this->timestamps($quand)));
            $crees++;

            foreach ([$serge, $roger] as $uid) {
                $this->insert('discussion_conversation_user', array_merge([
                    'discussion_conversation_id' => $convId,
                    'user_id' => $uid,
                    'is_admin' => $uid === $serge,
                    'last_read_at' => $uid === $serge ? $quand : null,
                ], $this->timestamps($quand)));
            }
            $this->insert('discussion_messages', array_merge([
                'conversation_id' => $convId,
                'user_id' => $serge,
                'body' => 'Roger, la commande hebdomadaire d’huile végétale et de café passe sous seuil — bon d’achat à valider.',
            ], $this->timestamps($quand)));
            $crees++;
        }

        return $crees;
    }

    private function seedAuditLogs(DemoContext $ctx): int
    {
        if (! $this->tableExists('audit_logs')) {
            return 0;
        }
        $crees = 0;
        $manager = $this->userIdByEmail('jean-paul.mbida@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $entries = [
            ['event_type' => 'demo_init', 'action' => '[demo] Vérification des tarifs & capacités hôtel', 'module' => 'hotel'],
            ['event_type' => 'demo_proc', 'action' => '[demo] Validation du bon de commande fournisseur', 'module' => 'economat'],
        ];
        if ($ctx->hasModule('restaurant')) {
            $entries[] = ['event_type' => 'demo_pos', 'action' => '[demo] Ouverture service restauration & carte', 'module' => 'restaurant'];
        }
        if ($ctx->hasModule('ledger')) {
            $entries[] = ['event_type' => 'demo_ledger', 'action' => '[demo] Initialisation exercice SYSCOHADA & journaux', 'module' => 'ledger'];
        }

        foreach ($entries as $idx => $e) {
            if ($this->findId('audit_logs', ['event_type' => $e['event_type'], 'action' => $e['action']]) !== null) {
                continue;
            }
            $ts = $ctx->timeline->today->subDays($idx)->format('Y-m-d 09:00:00');
            $this->insert('audit_logs', array_merge([
                'user_id' => $manager,
                'event_type' => $e['event_type'],
                'action' => $e['action'],
                'module' => $e['module'],
                'ip_address' => '127.0.0.1',
                'payload' => $this->json(['seed' => $ctx->config['seed'] ?? 202601]),
            ], $this->timestamps($ts)));
            $crees++;
        }

        return $crees;
    }

    private function seedDataRecovery(DemoContext $ctx): int
    {
        if (! $this->tableExists('recovery_cases')) {
            return 0;
        }

        $ref = 'DEMO-REC-001';
        if ($this->findId('recovery_cases', ['reference' => $ref]) !== null) {
            return 0;
        }

        $crees = 0;
        $director = $this->userIdByEmail('jean-paul.mbida@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $controller = $this->userIdByEmail('henriette.ngono@'.StaffSeeder::DOMAINE) ?? $director;
        $cutoverDate = $ctx->timeline->start->subDay();
        $ts = $ctx->timeline->start->format('Y-m-d 18:00:00');

        $services = ['hotel', 'economat', 'comptabilite'];
        if ($ctx->hasModule('restaurant')) {
            $services[] = 'restaurant';
        }
        if ($ctx->hasModule('shop')) {
            $services[] = 'shop';
        }

        $caseId = $this->insert('recovery_cases', array_merge([
            'reference' => $ref,
            'type' => 'migration',
            'title' => 'Migration historique Euresto / Sage 100 vers Wetchah',
            'source_system' => 'Euresto PMS & Sage 100 Comptabilité',
            'timezone' => 'Africa/Douala',
            'cutover_at' => $cutoverDate->format('Y-m-d 23:59:59'),
            'period_start_at' => $cutoverDate->subDays(30)->format('Y-m-d 00:00:00'),
            'period_end_at' => $cutoverDate->format('Y-m-d 23:59:59'),
            'services' => $this->json($services),
            'status' => 'reconciled',
            'reference_totals' => $this->json(['hotel' => 450000000, 'economat' => 125000000]),
            'notes' => '[demo] Dossier de reprise des antécédents et rapprochement initial',
            'created_by' => $director,
            'validated_by' => $controller,
            'validated_at' => $ts,
        ], $this->timestamps($ts)));
        $crees++;

        if ($this->tableExists('recovery_registers')) {
            $regId = $this->insert('recovery_registers', array_merge([
                'recovery_case_id' => $caseId,
                'service' => 'hotel',
                'source_name' => 'Carnet Réception Euresto',
                'series_code' => 'EUR-FAC',
                'expected_start_number' => 101,
                'expected_end_number' => 102,
                'expected_count' => 2,
                'created_by' => $director,
            ], $this->timestamps($ts)));
            $crees++;

            if ($this->tableExists('recovery_items')) {
                for ($k = 1; $k <= 2; $k++) {
                    $extRef = 'EUR-2026-'.(100 + $k);
                    $amount = 4500000 * $k;
                    $itemId = $this->insert('recovery_items', array_merge([
                        'recovery_case_id' => $caseId,
                        'recovery_register_id' => $regId,
                        'service' => 'hotel',
                        'document_type' => 'hotel_invoice',
                        'source_origin' => 'euresto_legacy',
                        'external_reference' => $extRef,
                        'content_hash' => hash('sha256', $extRef.'|'.$amount),
                        'real_occurred_at' => $cutoverDate->subDays($k)->format('Y-m-d 15:00:00'),
                        'business_date' => $cutoverDate->subDays($k)->toDateString(),
                        'accounting_date' => $cutoverDate->subDays($k)->toDateString(),
                        'paper_author_name' => 'Chef Réception',
                        'entered_by' => $director,
                        'validated_by' => $controller,
                        'validated_at' => $ts,
                        'applied_by' => $controller,
                        'applied_at' => $ts,
                        'amount_cents' => $amount,
                        'deposit_cents' => 0,
                        'cash_handling' => 'none',
                        'status' => 'applied',
                        'payload' => $this->json(['reference' => $extRef, 'guest' => 'Client Historique '.$k, 'total_cents' => $amount]),
                    ], $this->timestamps($ts)));
                    $crees++;

                    if ($this->tableExists('recovery_archives')) {
                        $this->insert('recovery_archives', array_merge([
                            'recovery_case_id' => $caseId,
                            'recovery_item_id' => $itemId,
                            'source_origin' => 'euresto_legacy',
                            'document_type' => 'hotel_invoice',
                            'external_number' => $extRef,
                            'document_date' => $cutoverDate->subDays($k)->toDateString(),
                            'third_party_name' => 'Client Historique '.$k,
                            'total_cents' => $amount,
                            'paid_cents' => $amount,
                            'tax_cents' => 0,
                            'payment_status' => 'paid',
                            'archived_by' => $controller,
                        ], $this->timestamps($ts)));
                        $crees++;
                    }
                }
            }
        }

        if ($this->tableExists('recovery_mappings')) {
            $firstRoomId = $ctx->rooms[0]['id'] ?? 1;
            $this->insertOnce('recovery_mappings', [
                'source_origin' => 'euresto_legacy',
                'mapping_type' => 'room',
                'external_key' => 'CH-ANC-01',
            ], array_merge([
                'internal_id' => (string) $firstRoomId,
                'internal_label' => 'Chambre '.($ctx->rooms[0]['number'] ?? '101'),
                'created_by' => $director,
            ], $this->timestamps($ts)));
            $crees++;
        }

        return $crees;
    }

    private function existeConversationDirecte(int $a, int $b): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1
             FROM discussion_conversations c
             JOIN discussion_conversation_user u1 ON u1.discussion_conversation_id = c.id AND u1.user_id = ?
             JOIN discussion_conversation_user u2 ON u2.discussion_conversation_id = c.id AND u2.user_id = ?
             WHERE c.is_group = false
             LIMIT 1'
        );
        $stmt->execute([$a, $b]);

        return $stmt->fetchColumn() !== false;
    }
}
