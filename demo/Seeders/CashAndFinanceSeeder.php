<?php

namespace Demo\Seeders;

use Demo\Support\DemoContext;

/**
 * Caisses multi-modules (sessions clôturées mensuelles, en attente de vérification et
 * ouvertes à J0, sorties de caisse, journal d'activité), dépenses d'exploitation et
 * budgets/prévisions (budget_lines & forecast_lines) alignés sur la capacité.
 *
 * Strictement filtré selon les modules actifs (ex. aucune caisse restaurant ni
 * dépense boutique si ces modules sont désactivés). Montants en centimes FCFA.
 */
class CashAndFinanceSeeder extends AbstractModuleSeeder
{
    public const REPERE_CHARGE = '[demo] Charge de démonstration';

    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Caisses, passations de service, dépenses, budget & prévisions';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $crees = 0;

        $crees += $this->seedCashSessionsAndHandovers($ctx);
        $crees += $this->seedExpenses($ctx);
        $crees += $this->seedBudgetAndForecast($ctx);

        return $crees;
    }

    private function seedCashSessionsAndHandovers(DemoContext $ctx): int
    {
        if (! $this->tableExists('cash_register_sessions')) {
            return 0;
        }

        $crees = 0;
        $rng = $ctx->rng;
        $today = $ctx->timeline->today;

        $recUser = $this->userIdByEmail('aurelie.nkoulou@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $restoUser = $this->userIdByEmail('carine.moukoko@'.StaffSeeder::DOMAINE) ?? $recUser;
        $shopUser = $this->userIdByEmail('ulrich.nana@'.StaffSeeder::DOMAINE) ?? $recUser;

        // Modules de caisse à peupler : uniquement ceux réellement actifs !
        $activeCashModules = [
            'reception' => ['user' => $recUser, 'base_open' => 5000000, 'base_sales' => 25000000],
        ];
        if ($ctx->hasModule('restaurant') && (int) ($ctx->config['restaurants_count'] ?? 0) > 0) {
            $activeCashModules['restaurant'] = ['user' => $restoUser, 'base_open' => 3000000, 'base_sales' => 18000000];
        }
        if ($ctx->hasModule('shop') && (int) ($ctx->config['shops_count'] ?? 0) > 0) {
            $activeCashModules['shop'] = ['user' => $shopUser, 'base_open' => 2000000, 'base_sales' => 9500000];
        }

        $lastClosedSessionByModule = [];
        $hasDisbursements = $this->tableExists('cash_register_disbursements');
        $hasActivities = $this->tableExists('cash_register_activities');

        foreach ($activeCashModules as $modKey => $meta) {
            if ($meta['user'] === null) {
                continue;
            }

            // 1. Sessions historiques mensuelles clôturées (2 par mois jusqu'à hier)
            $yesterday = $today->subDay();
            foreach ($ctx->timeline->months() as $mIdx => $m) {
                if ($m['start']->greaterThan($yesterday)) {
                    continue;
                }
                $maxDate = $m['end']->greaterThan($yesterday) ? $yesterday : $m['end'];
                $sampleDates = array_unique([$m['start']->toDateString(), $maxDate->toDateString()]);

                foreach ($sampleDates as $sIdx => $dStr) {
                    $openedAt = $dStr.' 07:30:00';
                    if ($this->findId('cash_register_sessions', ['module' => $modKey, 'opened_at' => $openedAt]) !== null) {
                        continue;
                    }
                    $closedAt = $dStr.' 21:30:00';
                    $openAmt = $meta['base_open'];
                    $theoClose = $openAmt + (int) round($meta['base_sales'] * $m['factor'] * ($rng->int(80, 130) / 100));
                    $discrepancy = ($mIdx === 0 && $sIdx === 0) ? -50000 : 0; // petit écart réaliste -500 F sur 1 caisse
                    $actualClose = max(0, $theoClose + $discrepancy);

                    $sessId = $this->insert('cash_register_sessions', array_merge([
                        'user_id' => $meta['user'],
                        'module' => $modKey,
                        'opened_at' => $openedAt,
                        'closed_at' => $closedAt,
                        'opening_amount' => $openAmt,
                        'theoretical_closing_amount' => $theoClose,
                        'actual_closing_amount' => $actualClose,
                        'discrepancy_amount' => $discrepancy,
                        'notes' => "[demo] Caisse {$modKey} — {$dStr}",
                        'closing_notes' => $discrepancy !== 0 ? 'Écart mineur de rendu monnaie justifié' : 'Clôture conforme',
                    ], $this->timestamps($openedAt)));
                    $crees++;
                    $lastClosedSessionByModule[$modKey] = ['id' => $sessId, 'amount' => $actualClose, 'closed_at' => $closedAt, 'user' => $meta['user']];

                    if ($hasDisbursements && $sIdx === 0) {
                        $this->insert('cash_register_disbursements', array_merge([
                            'cash_register_session_id' => $sessId,
                            'user_id' => $meta['user'],
                            'amount' => 1500000, // 15 000 FCFA
                            'reason' => '[demo] Petite caisse — courses urgentes & courses taxi',
                        ], $this->timestamps($dStr.' 13:00:00')));
                        $crees++;
                    }
                    if ($hasActivities) {
                        $this->insert('cash_register_activities', array_merge([
                            'cash_register_session_id' => $sessId,
                            'user_id' => $meta['user'],
                            'action' => 'session_closed',
                            'description' => "Clôture caisse {$modKey}",
                            'amount' => $actualClose,
                            'payment_method' => 'cash',
                            'occurred_at' => $closedAt,
                        ], $this->timestamps($closedAt)));
                        $crees++;
                    }
                }
            }

            // 2. Session OUVERTE à J0 pour pouvoir encaisser immédiatement
            $todayOpenAt = $today->format('Y-m-d 07:30:00');
            if ($this->findId('cash_register_sessions', ['module' => $modKey, 'opened_at' => $todayOpenAt]) === null) {
                $openSessId = $this->insert('cash_register_sessions', array_merge([
                    'user_id' => $meta['user'],
                    'module' => $modKey,
                    'opened_at' => $todayOpenAt,
                    'closed_at' => null,
                    'opening_amount' => $meta['base_open'],
                    'notes' => "[demo] Caisse active du jour ({$modKey})",
                ], $this->timestamps($todayOpenAt)));
                $crees++;
                $ctx->cashSessionIds[$modKey] = $openSessId;

                // Passation de service depuis la dernière caisse clôturée
                if (isset($lastClosedSessionByModule[$modKey]) && $this->tableExists('shift_handovers')) {
                    $prev = $lastClosedSessionByModule[$modKey];
                    $this->insert('shift_handovers', array_merge([
                        'module' => $modKey,
                        'status' => 'accepted',
                        'from_user_id' => $prev['user'],
                        'from_session_id' => $prev['id'],
                        'handed_amount' => $prev['amount'],
                        'instructions' => '[demo] Fonds de caisse vérifiés et remis au quart suivant',
                        'handed_at' => $prev['closed_at'],
                        'to_user_id' => $meta['user'],
                        'to_session_id' => $openSessId,
                        'received_amount' => $prev['amount'],
                        'discrepancy_amount' => 0,
                        'taken_at' => $todayOpenAt,
                    ], $this->timestamps($todayOpenAt)));
                    $crees++;
                }
            }
        }

        return $crees;
    }

    private function seedExpenses(DemoContext $ctx): int
    {
        if (! $this->tableExists('expenses')) {
            return 0;
        }
        $crees = 0;
        $o = $this->data['operations'] ?? [];
        $par = $this->userIdByEmail('victor.bilong@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $methodes = ['cash', 'bank_transfer', 'orange_money', 'mtn_momo'];
        $hasTech = $ctx->hasModule('technique');
        $hasResto = $ctx->hasModule('restaurant') && (int) ($ctx->config['restaurants_count'] ?? 0) > 0;

        foreach ($o['expenses'] ?? [] as $i => $charge) {
            if ($charge['category'] === 'maintenance' && ! $hasTech) {
                continue;
            }
            if ($charge['category'] === 'purchase' && ! $hasResto && str_contains(mb_strtolower($charge['label']), 'cuisine')) {
                continue;
            }
            $montantCentimes = $ctx->rng->roundFcfa((float) $charge['amount'] * $ctx->priceFactor()) * 100;
            if ($this->findId('expenses', ['label' => $charge['label']]) !== null) {
                continue;
            }

            // Répartit les charges uniformément de start_date à aujourd'hui
            $daysSpan = max(1, $ctx->timeline->totalDays() - 1);
            $offset = (int) floor(($i / max(1, count($o['expenses']))) * $daysSpan);
            $occDate = $ctx->timeline->start->addDays($offset)->format('Y-m-d 10:00:00');

            $this->insert('expenses', array_merge([
                'occurred_at' => $occDate,
                'category' => $charge['category'],
                'label' => $charge['label'],
                'amount' => $montantCentimes,
                'payment_method' => $methodes[$i % count($methodes)],
                'recorded_by' => $par,
                'notes' => self::REPERE_CHARGE,
            ], $this->timestamps($occDate)));
            $crees++;
        }

        return $crees;
    }

    private function seedBudgetAndForecast(DemoContext $ctx): int
    {
        $crees = 0;
        $o = $this->data['operations'] ?? [];
        $annee = $ctx->timeline->today->year;
        $martin = $this->userIdByEmail('martin.eyoum@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $henriette = $this->userIdByEmail('henriette.ngono@'.StaffSeeder::DOMAINE) ?? $martin;

        // Adapte le budget à la capacité d'hébergement configurée
        $scaleFactor = max(0.4, ($ctx->totalRoomsConfigured() / 20.0) * $ctx->priceFactor());
        $hasResto = $ctx->hasModule('restaurant') && (int) ($ctx->config['restaurants_count'] ?? 0) > 0;
        $hasShop = $ctx->hasModule('shop') && (int) ($ctx->config['shops_count'] ?? 0) > 0;

        $skipCenter = fn (string $centre): bool => ($centre === 'restaurant' && ! $hasResto) || ($centre === 'boutique' && ! $hasShop);

        if ($this->tableExists('budget_lines') && ! empty($o['budget_fcfa'])) {
            foreach ($o['budget_fcfa'] as $centre => $natures) {
                if ($skipCenter($centre)) {
                    continue;
                }
                foreach (['revenue', 'cost'] as $nature) {
                    $serie = $natures[$nature] ?? null;
                    if (! is_array($serie) || count($serie) !== 12) {
                        continue;
                    }
                    if ($this->findId('budget_lines', ['year' => $annee, 'center' => $centre, 'nature' => $nature]) !== null) {
                        continue;
                    }
                    $ligne = [
                        'year' => $annee,
                        'center' => $centre,
                        'nature' => $nature,
                        'status' => 'validated',
                        'validated_by' => $henriette,
                        'validated_at' => $ctx->timeline->start->format('Y-m-d 09:00:00'),
                        'updated_by' => $martin,
                    ];
                    foreach (range(1, 12) as $m) {
                        $ligne['m'.$m] = (int) round((int) $serie[$m - 1] * $scaleFactor) * 100;
                    }
                    $this->insert('budget_lines', array_merge($ligne, $this->timestamps()));
                    $crees++;
                }
            }
        }

        if ($this->tableExists('forecast_lines') && ! empty($o['budget_fcfa'])) {
            foreach ($o['budget_fcfa'] as $centre => $natures) {
                if ($skipCenter($centre)) {
                    continue;
                }
                foreach (['revenue', 'cost'] as $nature) {
                    $serie = $natures[$nature] ?? null;
                    if (! is_array($serie) || count($serie) !== 12) {
                        continue;
                    }
                    if ($this->findId('forecast_lines', ['year' => $annee, 'center' => $centre, 'nature' => $nature]) !== null) {
                        continue;
                    }
                    $ligne = [
                        'year' => $annee,
                        'center' => $centre,
                        'nature' => $nature,
                        'status' => 'validated',
                        'validated_by' => $henriette,
                        'validated_at' => $ctx->timeline->today->subDays(5)->format('Y-m-d 11:00:00'),
                        'updated_by' => $martin,
                    ];
                    foreach (range(1, 12) as $m) {
                        // Réactualisation réaliste (+4 %)
                        $ligne['m'.$m] = (int) round((int) $serie[$m - 1] * $scaleFactor * 1.04) * 100;
                    }
                    $this->insert('forecast_lines', array_merge($ligne, $this->timestamps()));
                    $crees++;
                }
            }
        }

        return $crees;
    }
}
