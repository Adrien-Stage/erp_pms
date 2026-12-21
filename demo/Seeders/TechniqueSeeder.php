<?php

namespace Demo\Seeders;

/**
 * Service Technique & Maintenance (module technique) :
 * - Spécialités des techniciens (technician_specialties)
 * - Demandes d'intervention technique (DIT-DEMO-*) multi-mois & J0 sur tous statuts
 */
class TechniqueSeeder extends AbstractModuleSeeder
{
    public function module(): ?string
    {
        return 'technique';
    }

    public function label(): string
    {
        return 'Technique & Maintenance : spécialités et demandes d’intervention';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $crees = 0;

        // 1. Spécialités des techniciens
        if ($this->tableExists('technician_specialties')) {
            foreach ($this->data['staff']['staff'] ?? [] as $personne) {
                if (empty($personne['specialties'])) {
                    continue;
                }
                $uid = $this->userIdByEmail($personne['email'], false);
                if ($uid === null) {
                    continue;
                }
                foreach ($personne['specialties'] as $spec) {
                    $this->insertOnce('technician_specialties', ['user_id' => $uid, 'specialty' => $spec], $this->timestamps());
                    $crees++;
                }
            }
        }

        if (! $this->tableExists('maintenance_requests')) {
            return $crees;
        }

        // 2. Demandes d'intervention (J0 + historique mensuel)
        $odile = $this->userIdByEmail('odile.manga@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $alain = $this->userIdByEmail('alain.messi@'.StaffSeeder::DOMAINE) ?? $odile;
        $didier = $this->userIdByEmail('didier.nkwenti@'.StaffSeeder::DOMAINE) ?? $alain;
        $rooms = $this->pdo->query('SELECT id, number FROM rooms WHERE is_active = true ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);

        $firstRoomId = isset($rooms[0]) ? (int) $rooms[0]['id'] : null;
        $firstRoomNum = $rooms[0]['number'] ?? '205';

        // Cas J0 opérationnels
        $j0Requests = [
            [
                'reference' => 'DIT-DEMO-0001',
                'status' => 'open',
                'priority' => 'urgent',
                'specialty' => 'climatisation',
                'room_id' => $firstRoomId,
                'location' => "Chambre {$firstRoomNum}",
                'title' => 'Climatiseur défaillant et fuite d\'eau',
                'description' => '[demo] Fuite détectée sur l\'unité murale lors du passage ménage.',
                'department' => $ctx->hasModule('housekeeping') ? 'housekeeping' : 'reception',
                'source' => 'manual',
                'requested_by' => $odile,
                'room_blocked' => false,
                'reopened_count' => 0,
                'assigned_to' => null,
                'assigned_by' => null,
                'assigned_at' => null,
                'when' => $ctx->timeline->today->format('Y-m-d 08:20:00'),
            ],
            [
                'reference' => 'DIT-DEMO-0002',
                'status' => 'assigned',
                'priority' => 'high',
                'specialty' => 'froid',
                'room_id' => null,
                'location' => 'Chambre froide / Local technique',
                'title' => 'Sonde de température instable',
                'description' => '[demo] Écart de +4°C constaté ce matin sur la régulation froid.',
                'department' => $ctx->hasModule('restaurant') ? 'restaurant' : 'economat',
                'source' => 'manual',
                'requested_by' => $alain,
                'room_blocked' => false,
                'reopened_count' => 0,
                'assigned_to' => $didier,
                'assigned_by' => $alain,
                'assigned_at' => $ctx->timeline->today->format('Y-m-d 08:40:00'),
                'when' => $ctx->timeline->today->format('Y-m-d 08:25:00'),
            ],
        ];

        foreach ($j0Requests as $d) {
            $when = $d['when'];
            unset($d['when']);
            if ($this->findId('maintenance_requests', ['reference' => $d['reference']]) !== null) {
                continue;
            }
            $reqId = $this->insert('maintenance_requests', array_merge($d, $this->timestamps($when)));
            $crees++;
            if ($this->tableExists('maintenance_request_events')) {
                $this->insert('maintenance_request_events', [
                    'maintenance_request_id' => $reqId,
                    'user_id' => $d['requested_by'],
                    'event' => 'created',
                    'notes' => $d['description'],
                    'created_at' => $when,
                ]);
                $crees++;
            }
        }

        // Interventions historiques mensuelles (closed/done/submitted/in_progress)
        $titles = [
            ['plomberie', 'Remplacement robinetterie lavabo', 'normal', 'done'],
            ['electricite', 'Changement disjoncteur différentiel', 'high', 'done'],
            ['climatisation', 'Entretien filtre & gaz split', 'normal', 'submitted'],
            ['menuiserie', 'Réglage serrure magnétique porte', 'normal', 'in_progress'],
        ];
        $seq = 10;
        foreach ($ctx->timeline->months() as $mIdx => $m) {
            $nbMonth = max(1, min(3, (int) round($ctx->totalRoomsConfigured() / 20)));
            for ($k = 0; $k < $nbMonth; $k++) {
                $ref = 'DIT-DEMO-'.str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                if ($this->findId('maintenance_requests', ['reference' => $ref]) !== null) {
                    continue;
                }
                [$spec, $title, $prio, $stat] = $titles[($mIdx + $k) % count($titles)];
                $room = $rooms !== [] ? $rooms[($mIdx + $k) % count($rooms)] : null;
                $date = $m['start']->addDays($ctx->rng->int(0, max(0, $m['days'] - 1)))->format('Y-m-d 10:00:00');
                $this->insert('maintenance_requests', array_merge([
                    'reference' => $ref,
                    'status' => $stat,
                    'priority' => $prio,
                    'specialty' => $spec,
                    'room_id' => $room ? (int) $room['id'] : null,
                    'location' => $room ? "Chambre {$room['number']}" : 'Parties communes',
                    'title' => $title,
                    'description' => "[demo] Intervention mensuelle {$m['label']}",
                    'department' => 'technique_maintenance',
                    'source' => 'manual',
                    'requested_by' => $alain,
                    'room_blocked' => false,
                    'reopened_count' => 0,
                    'assigned_to' => $didier,
                    'assigned_by' => $alain,
                    'assigned_at' => $date,
                ], $this->timestamps($date)));
                $crees++;
            }
        }

        return $crees;
    }
}
