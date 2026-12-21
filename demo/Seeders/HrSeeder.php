<?php

namespace Demo\Seeders;

/**
 * Ressources Humaines (module rh) : dossiers salariés, périodes d'emploi,
 * contrats (CDI, CDD, Stage) et historique RH.
 *
 * Montants de salaire en centimes FCFA.
 */
class HrSeeder extends AbstractModuleSeeder
{
    public const MARQUEUR_MATRICULE = 'DEMO-EMP-';

    private const BASE_SALARIES_FCFA = [
        'manager' => 450000,
        'finance_manager' => 420000,
        'controller' => 380000,
        'accountant' => 280000,
        'auditor' => 240000,
        'supervisor' => 220000,
        'reception_manager' => 260000,
        'restaurant_manager' => 260000,
        'housekeeping_manager' => 210000,
        'maintenance_manager' => 230000,
        'purchasing_manager' => 250000,
        'storekeeper' => 195000,
        'chef' => 270000,
        'sommelier' => 185000,
        'cashier' => 150000,
        'receptionist' => 165000,
        'night_auditor' => 175000,
        'waiter' => 125000,
        'shop_assistant' => 140000,
        'housekeeping' => 115000,
        'technician' => 165000,
        'hr_manager' => 320000,
    ];

    public function module(): ?string
    {
        return 'rh';
    }

    public function label(): string
    {
        return 'Ressources humaines, dossiers et contrats';
    }

    public function seed(): int
    {
        if (! $this->tableExists('hr_employees')) {
            return 0;
        }

        $ctx = $this->context();
        $rng = $ctx->rng;
        $depts = $this->tableExists('departments')
            ? $this->pdo->query('SELECT slug, id FROM departments')->fetchAll(\PDO::FETCH_KEY_PAIR)
            : [];
        $defaultRegimeId = $this->tableExists('work_regimes')
            ? ($this->pdo->query('SELECT id FROM work_regimes ORDER BY id LIMIT 1')->fetchColumn() ?: null)
            : null;
        $hrActorId = $this->userIdByEmail('jean-paul.mbida@'.StaffSeeder::DOMAINE);
        $crees = 0;
        $rank = 1;

        foreach ($this->data['staff']['staff'] ?? [] as $personne) {
            $userId = $this->userIdByEmail($personne['email'], false);
            if ($userId === null) {
                continue;
            }

            $matricule = sprintf('%s%03d', self::MARQUEUR_MATRICULE, $rank++);
            $existant = $this->findId('hr_employees', ['user_id' => $userId])
                ?? $this->findId('hr_employees', ['matricule' => $matricule]);

            if ($existant !== null) {
                continue;
            }

            $parts = explode(' ', trim((string) $personne['name']), 2);
            $firstName = $parts[0] ?? 'Collaborateur';
            $lastName = $parts[1] ?? 'Hôtel';
            $deptId = $depts[$personne['department'] ?? ''] ?? null;
            $hiredAt = $ctx->timeline->start->subMonths($rng->int(3, 36))->toDateString();
            $salaryFcfa = (int) round((self::BASE_SALARIES_FCFA[$personne['role'] ?? ''] ?? 150000) * $ctx->priceFactor());
            $contractType = ($rank % 5 === 0) ? 'CDD' : 'CDI';

            $employeeId = $this->insert('hr_employees', array_merge([
                'matricule' => $matricule,
                'user_id' => $userId,
                'department_id' => $deptId,
                'work_regime_id' => $defaultRegimeId ? (int) $defaultRegimeId : null,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'gender' => ($rank % 2 === 0) ? 'F' : 'M',
                'birth_date' => '199'.($rank % 8).'-0'.(($rank % 9) + 1).'-14',
                'birth_place' => $rng->pick(['Douala', 'Yaoundé', 'Bafoussam', 'Dschang', 'Kribi', 'Garoua']),
                'nationality' => 'Camerounaise',
                'national_id_number' => 'CM-CNI-'.str_pad((string) (102400 + $rank * 17), 8, '0', STR_PAD_LEFT),
                'cnps_number' => 'CNPS-'.str_pad((string) (330000 + $rank * 13), 8, '0', STR_PAD_LEFT),
                'personal_email' => $personne['email'],
                'phone' => $personne['phone'] ?? '+237 655000000',
                'job_title' => $personne['title'] ?? 'Employé hôtelier',
                'status' => 'actif',
                'hired_at' => $hiredAt,
                'created_by' => $hrActorId,
            ], $this->timestamps($hiredAt.' 09:00:00')));
            $crees++;

            if ($this->tableExists('hr_employment_periods')) {
                $periodId = $this->insert('hr_employment_periods', array_merge([
                    'employee_id' => $employeeId,
                    'department_id' => $deptId,
                    'job_title' => $personne['title'] ?? 'Employé hôtelier',
                    'started_at' => $hiredAt,
                    'is_current' => true,
                    'created_by' => $hrActorId,
                ], $this->timestamps($hiredAt.' 09:00:00')));
                $crees++;
            } else {
                $periodId = null;
            }

            if ($this->tableExists('hr_contracts')) {
                $this->insert('hr_contracts', array_merge([
                    'employee_id' => $employeeId,
                    'employment_period_id' => $periodId,
                    'contract_type' => $contractType,
                    'reference' => sprintf('CTR-%d-%03d', (int) substr($hiredAt, 0, 4), $rank),
                    'job_title' => $personne['title'] ?? 'Employé hôtelier',
                    'department_id' => $deptId,
                    'starts_at' => $hiredAt,
                    'ends_at' => $contractType === 'CDD' ? date('Y-m-d', strtotime($hiredAt.' +12 months')) : null,
                    'effective_at' => $hiredAt,
                    'base_salary_cents' => $rng->roundFcfa($salaryFcfa) * 100,
                    'status' => 'actif',
                    'created_by' => $hrActorId,
                ], $this->timestamps($hiredAt.' 09:00:00')));
                $crees++;
            }

            if ($this->tableExists('hr_employee_histories')) {
                $this->insert('hr_employee_histories', array_merge([
                    'employee_id' => $employeeId,
                    'event_type' => 'embauche',
                    'effective_at' => $hiredAt,
                    'summary' => 'Embauche au poste de '.($personne['title'] ?? 'Employé'),
                    'actor_id' => $hrActorId,
                ], $this->timestamps($hiredAt.' 09:00:00')));
                $crees++;
            }
        }

        // Ajoute quelques collaborateurs sans compte logiciel (ex. plongeurs, bagagistes, stagiaires).
        $extras = max(2, (int) round($ctx->totalRoomsConfigured() / 12));
        $extraNames = [
            ['Njoya', 'Ibrahim', 'Bagagiste', 'reception'],
            ['Mefire', 'Aïcha', 'Commis de cuisine', 'restaurant'],
            ['Ngando', 'Benoît', 'Jardinier & piscine', 'technique_maintenance'],
            ['Tchoupo', 'Carole', 'Lingère', 'housekeeping'],
            ['Mballa', 'Désiré', 'Stagiaire accueil', 'reception'],
        ];
        for ($i = 0; $i < min($extras, count($extraNames)); $i++) {
            [$last, $first, $job, $deptSlug] = $extraNames[$i];
            $matricule = sprintf('%sS%02d', self::MARQUEUR_MATRICULE, $i + 1);
            if ($this->findId('hr_employees', ['matricule' => $matricule]) !== null) {
                continue;
            }
            $hiredAt = $ctx->timeline->start->toDateString();
            $deptId = $depts[$deptSlug] ?? null;
            $empId = $this->insert('hr_employees', array_merge([
                'matricule' => $matricule,
                'department_id' => $deptId,
                'work_regime_id' => $defaultRegimeId ? (int) $defaultRegimeId : null,
                'first_name' => $first,
                'last_name' => $last,
                'nationality' => 'Camerounaise',
                'job_title' => $job,
                'status' => 'actif',
                'hired_at' => $hiredAt,
                'created_by' => $hrActorId,
            ], $this->timestamps($hiredAt.' 08:30:00')));
            $crees++;

            if ($this->tableExists('hr_contracts')) {
                $this->insert('hr_contracts', array_merge([
                    'employee_id' => $empId,
                    'contract_type' => str_contains($job, 'Stagiaire') ? 'Stage' : 'CDD',
                    'reference' => 'CTR-DEMO-'.($i + 1),
                    'job_title' => $job,
                    'department_id' => $deptId,
                    'starts_at' => $hiredAt,
                    'effective_at' => $hiredAt,
                    'base_salary_cents' => (str_contains($job, 'Stagiaire') ? 65000 : 110000) * 100,
                    'status' => 'actif',
                    'created_by' => $hrActorId,
                ], $this->timestamps($hiredAt.' 08:30:00')));
                $crees++;
            }
        }

        return $crees;
    }
}
