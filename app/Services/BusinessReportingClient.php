<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client de la console business : interroge l'API de reporting de chaque
 * établissement d'un propriétaire (wetchah_app) et consolide les données
 * exactes pour le pilotage à distance.
 */
class BusinessReportingClient
{
    private function baseUrl(Tenant $tenant): string
    {
        $container = $tenant->docker_app_container ?: ('meka-erp-'.$tenant->slug.'-app');

        return 'http://'.$container;
    }

    public function fetch(Tenant $tenant, string $path, array $query = []): ?array
    {
        if (! $tenant->provisioned_at) {
            return null;
        }

        $secret = app(TenantSecrets::class)->current($tenant, TenantSecrets::REPORTING);
        if ($secret === '') {
            Log::warning("[BusinessReporting] Aucun secret de service connu pour {$tenant->slug}.");

            return null;
        }

        try {
            $response = Http::withToken($secret)
                ->timeout(4)
                ->acceptJson()
                ->get($this->baseUrl($tenant).'/api/reporting/'.ltrim($path, '/'), array_filter($query, fn ($v) => $v !== null && $v !== ''));

            return $response->successful() ? (array) $response->json() : null;
        } catch (\Throwable $e) {
            Log::info("[BusinessReporting] {$tenant->slug} /{$path} injoignable : ".$e->getMessage());

            return null;
        }
    }

    private function queryParams(string $period, ?string $from = null, ?string $to = null): array
    {
        $params = ['period' => $period];
        if ($period === 'custom' && $from && $to) {
            $params['from'] = $from;
            $params['to'] = $to;
        }

        return $params;
    }

    /**
     * Vue d'ensemble 360° consolidée avec chiffres exacts par établissement.
     */
    public function overview(Collection $tenants, string $period, ?string $from = null, ?string $to = null): array
    {
        $query = $this->queryParams($period, $from, $to);
        $establishments = [];
        $unreachable = [];
        $alerts = [];
        $rangeLabel = '';

        $totals = [
            'revenue' => ['hotel' => 0, 'restaurant' => 0, 'shop' => 0, 'banquet' => 0, 'total' => 0],
            'revenue_previous' => 0,
            'expenses' => 0,
            'net' => 0,
            'rooms_total' => 0,
            'rooms_occupied' => 0,
            'available_nights' => 0,
            'sold_nights' => 0,
            'bookings' => 0,
            'staff' => 0,
            'cash_discrepancy' => 0,
            'receivables_due' => 0,
            'payables_due' => 0,
            'treasury_total' => 0,
        ];

        foreach ($tenants as $tenant) {
            $summary = $this->fetch($tenant, 'summary', $query);

            if ($summary === null) {
                $unreachable[] = $tenant->name;
                $establishments[] = [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'reachable' => false,
                ];

                continue;
            }

            if ($rangeLabel === '' && ! empty($summary['range_label'])) {
                $rangeLabel = (string) $summary['range_label'];
            }

            $rev = $summary['revenue'] ?? [];
            $revPrev = ($summary['revenue_previous']['total'] ?? 0);
            $occ = $summary['occupancy'] ?? [];
            $cash = $summary['cash'] ?? [];

            $expTotal = (int) ($summary['expenses_total'] ?? 0);
            $netTotal = isset($summary['net']) ? (int) $summary['net'] : ((int) ($rev['total'] ?? 0) - $expTotal);
            $recDue = (int) ($summary['receivables_due'] ?? 0);
            $payDue = (int) ($summary['payables_due'] ?? 0);
            $treasury = (int) ($summary['treasury_total'] ?? 0);
            $availNights = (int) ($occ['available_nights'] ?? 0);
            $soldNights = (int) ($occ['sold_nights'] ?? 0);

            $totals['revenue']['hotel'] += (int) ($rev['hotel'] ?? 0);
            $totals['revenue']['restaurant'] += (int) ($rev['restaurant'] ?? 0);
            $totals['revenue']['shop'] += (int) ($rev['shop'] ?? 0);
            $totals['revenue']['banquet'] += (int) ($rev['banquet'] ?? 0);
            $totals['revenue']['total'] += (int) ($rev['total'] ?? 0);
            $totals['revenue_previous'] += (int) $revPrev;
            $totals['expenses'] += $expTotal;
            $totals['net'] += $netTotal;
            $totals['rooms_total'] += (int) ($occ['rooms_total'] ?? 0);
            $totals['rooms_occupied'] += (int) ($occ['rooms_occupied'] ?? 0);
            $totals['available_nights'] += $availNights;
            $totals['sold_nights'] += $soldNights;
            $totals['bookings'] += (int) ($summary['bookings']['total'] ?? 0);
            $totals['staff'] += (int) ($summary['staff']['total'] ?? 0);
            $totals['cash_discrepancy'] += (int) ($cash['total_discrepancy'] ?? 0);
            $totals['receivables_due'] += $recDue;
            $totals['payables_due'] += $payDue;
            $totals['treasury_total'] += $treasury;

            $establishments[] = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'reachable' => true,
                'revenue' => (int) ($rev['total'] ?? 0),
                'revenue_hotel' => (int) ($rev['hotel'] ?? 0),
                'revenue_resto' => (int) ($rev['restaurant'] ?? 0),
                'revenue_shop' => (int) ($rev['shop'] ?? 0),
                'revenue_banquet' => (int) ($rev['banquet'] ?? 0),
                'revenue_trend' => $this->trend((int) ($rev['total'] ?? 0), (int) $revPrev),
                'expenses' => $expTotal,
                'net' => $netTotal,
                'occupancy' => (float) ($occ['period_rate'] ?? $occ['rate'] ?? 0),
                'occupancy_now' => (float) ($occ['rate'] ?? 0),
                'adr' => (int) ($occ['adr'] ?? 0),
                'revpar' => (int) ($occ['revpar'] ?? 0),
                'bookings' => (int) ($summary['bookings']['total'] ?? 0),
                'cash_gap' => (int) ($cash['total_discrepancy'] ?? 0),
                'sessions_with_gap' => (int) ($cash['sessions_with_gap'] ?? 0),
                'receivables_due' => $recDue,
                'payables_due' => $payDue,
                'treasury_total' => $treasury,
                'alerts' => (int) ($summary['alerts_count'] ?? 0),
            ];

            $detail = $this->fetch($tenant, 'alerts', $query);
            foreach (($detail['alerts'] ?? []) as $a) {
                $alerts[] = array_merge($a, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                    'slug' => $tenant->slug,
                ]);
            }
        }

        usort($establishments, function ($a, $b) {
            if (($a['reachable'] ?? false) !== ($b['reachable'] ?? false)) {
                return ($b['reachable'] ?? false) <=> ($a['reachable'] ?? false);
            }

            return ($b['revenue'] ?? 0) <=> ($a['revenue'] ?? 0);
        });

        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($alerts, fn ($a, $b) => ($order[$a['severity'] ?? 'low'] ?? 3) <=> ($order[$b['severity'] ?? 'low'] ?? 3));

        $periodOccRate = $totals['available_nights'] > 0
            ? round($totals['sold_nights'] / $totals['available_nights'] * 100, 1)
            : ($totals['rooms_total'] > 0 ? round($totals['rooms_occupied'] / $totals['rooms_total'] * 100, 1) : 0.0);

        $totals['adr'] = $totals['sold_nights'] > 0 ? intdiv($totals['revenue']['hotel'], $totals['sold_nights']) : 0;
        $totals['revpar'] = $totals['available_nights'] > 0 ? intdiv($totals['revenue']['hotel'], $totals['available_nights']) : 0;

        return [
            'period' => $period,
            'range_label' => $rangeLabel,
            'currency' => 'XAF',
            'totals' => $totals,
            'revenue_trend' => $this->trend($totals['revenue']['total'], $totals['revenue_previous']),
            'occupancy_rate' => $periodOccRate,
            'establishments' => $establishments,
            'alerts' => $alerts,
            'unreachable' => $unreachable,
            'count_total' => $tenants->count(),
            'count_reachable' => count($tenants) - count($unreachable),
            'generated_at' => now()->format('H:i:s'),
        ];
    }

    /**
     * Statistiques comparatives entre établissements.
     */
    public function statistics(Collection $tenants, string $period, ?string $from = null, ?string $to = null): array
    {
        $query = $this->queryParams($period, $from, $to);
        $rows = [];
        $labels = [];
        $unreachable = [];

        foreach ($tenants as $tenant) {
            $summary = $this->fetch($tenant, 'summary', $query);
            if ($summary === null) {
                $unreachable[] = $tenant->name;

                continue;
            }

            $rev = $summary['revenue'] ?? [];
            $revTotal = (int) ($rev['total'] ?? 0);
            $revPrev = (int) ($summary['revenue_previous']['total'] ?? 0);
            $occ = $summary['occupancy'] ?? [];
            $rooms = (int) ($occ['rooms_total'] ?? 0);
            $bookings = (int) ($summary['bookings']['total'] ?? 0);

            $series = $this->fetch($tenant, 'revenue', $query);
            $s = $series['series'] ?? null;
            $points = [];
            if ($s) {
                if (empty($labels)) {
                    $labels = $s['labels'] ?? [];
                }
                $n = count($s['labels'] ?? []);
                for ($i = 0; $i < $n; $i++) {
                    $points[] = ($s['hotel'][$i] ?? 0) + ($s['restaurant'][$i] ?? 0) + ($s['shop'][$i] ?? 0) + ($s['banquet'][$i] ?? 0);
                }
            }

            $rows[] = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'revenue' => $revTotal,
                'by_pole' => [
                    'hotel' => (int) ($rev['hotel'] ?? 0),
                    'restaurant' => (int) ($rev['restaurant'] ?? 0),
                    'shop' => (int) ($rev['shop'] ?? 0),
                    'banquet' => (int) ($rev['banquet'] ?? 0),
                ],
                'occupancy' => (float) ($occ['period_rate'] ?? $occ['rate'] ?? 0),
                'adr' => (int) ($occ['adr'] ?? 0),
                'revpar' => (int) ($occ['revpar'] ?? 0),
                'rooms' => $rooms,
                'bookings' => $bookings,
                'revenue_per_room' => $rooms > 0 ? intdiv($revTotal, $rooms) : 0,
                'avg_booking' => $bookings > 0 ? intdiv($revTotal, $bookings) : 0,
                'trend' => $this->trend($revTotal, $revPrev),
                'trend_raw' => $revPrev > 0 ? round(($revTotal - $revPrev) / $revPrev * 100, 1) : ($revTotal > 0 ? 100.0 : 0.0),
                'series' => $points,
            ];
        }

        $reachable = collect($rows);
        $count = $reachable->count();
        $totalRevenue = $reachable->sum('revenue');
        $totalRooms = $reachable->sum('rooms');
        $totalBookings = $reachable->sum('bookings');

        $derived = [
            'avg_revenue' => $count > 0 ? intdiv($totalRevenue, $count) : 0,
            'avg_basket' => $totalBookings > 0 ? intdiv($totalRevenue, $totalBookings) : 0,
            'avg_occupancy' => $count > 0 ? round($reachable->avg('occupancy'), 1) : 0.0,
            'revenue_per_room' => $totalRooms > 0 ? intdiv($totalRevenue, $totalRooms) : 0,
        ];

        $byRevenue = $reachable->sortByDesc('revenue')->values();
        $byTrend = $reachable->sortByDesc('trend_raw')->values();
        $rankings = [
            'top' => $byRevenue->first(),
            'flop' => $count > 1 ? $byRevenue->last() : null,
            'top_riser' => $byTrend->first(),
            'top_faller' => $count > 1 ? $byTrend->last() : null,
        ];

        return [
            'period' => $period,
            'currency' => 'XAF',
            'labels' => $labels,
            'establishments' => $byRevenue->all(),
            'derived' => $derived,
            'rankings' => $rankings,
            'unreachable' => $unreachable,
            'count' => $count,
            'generated_at' => now()->format('H:i:s'),
        ];
    }

    /**
     * Analytique clientèle consolidée.
     */
    public function customers(Collection $tenants, string $period, ?string $from = null, ?string $to = null): array
    {
        $query = $this->queryParams($period, $from, $to);
        $unreachable = [];
        $merged = [];
        $geo = [];
        $rfm = [];
        $keys = [];
        $home = 'CM';

        $totals = [
            'raw_customers' => 0, 'new' => 0, 'without_email' => 0,
            'with_country' => 0, 'domestic' => 0, 'stayed' => 0,
            'repeat' => 0, 'revenue' => 0, 'stays' => 0, 'ltv_sum' => 0,
        ];

        foreach ($tenants as $tenant) {
            $data = $this->fetch($tenant, 'customers', $query);
            if ($data === null) {
                $unreachable[] = $tenant->name;

                continue;
            }

            $home = $data['home_country'] ?? $home;

            foreach ($totals as $k => $_) {
                $key = $k === 'raw_customers' ? 'customers' : $k;
                $totals[$k] += (int) ($data['totals'][$key] ?? 0);
            }

            foreach (($data['customer_keys'] ?? []) as $k) {
                $keys[$k] = true;
            }

            foreach (($data['rfm'] ?? []) as $segment => $count) {
                $rfm[$segment] = ($rfm[$segment] ?? 0) + (int) $count;
            }

            foreach (($data['geo'] ?? []) as $g) {
                $iso = $g['country'] ?? null;
                if (! $iso) {
                    continue;
                }
                $geo[$iso] ??= [
                    'country' => $iso,
                    'name' => $g['name'] ?? $iso,
                    'continent' => $g['continent'] ?? null,
                    'numeric' => $g['numeric'] ?? null,
                    'customers' => 0,
                    'revenue' => 0,
                ];
                $geo[$iso]['customers'] += (int) ($g['customers'] ?? 0);
                $geo[$iso]['revenue'] += (int) ($g['revenue'] ?? 0);
            }

            $rows = array_merge($data['top_revenue'] ?? [], $data['top_profitable'] ?? []);
            $seen = [];
            foreach ($rows as $r) {
                $key = (string) ($r['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                if (str_starts_with($key, 'id:')) {
                    $key = $tenant->slug.':'.$key;
                }
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $merged[$key] ??= [
                    'name' => $r['name'] ?? '—',
                    'email' => $r['email'] ?? null,
                    'country' => $r['country'] ?? null,
                    'continent' => $r['continent'] ?? null,
                    'revenue' => 0,
                    'nights' => 0,
                    'bookings' => 0,
                    'ltv' => 0,
                    'is_vip' => false,
                    'establishments' => [],
                ];

                $merged[$key]['revenue'] += (int) ($r['revenue'] ?? 0);
                $merged[$key]['nights'] += (int) ($r['nights'] ?? 0);
                $merged[$key]['bookings'] += (int) ($r['bookings'] ?? 0);
                $merged[$key]['ltv'] += (int) ($r['ltv'] ?? 0);
                $merged[$key]['is_vip'] = $merged[$key]['is_vip'] || (bool) ($r['is_vip'] ?? false);
                $merged[$key]['establishments'][] = $tenant->name;

                if (! $merged[$key]['country'] && ! empty($r['country'])) {
                    $merged[$key]['country'] = $r['country'];
                    $merged[$key]['continent'] = $r['continent'] ?? null;
                }
            }
        }

        foreach ($merged as &$row) {
            $row['establishments'] = array_values(array_unique($row['establishments']));
            $row['revenue_per_night'] = $row['nights'] > 0 ? intdiv($row['revenue'], $row['nights']) : 0;
        }
        unset($row);

        $customerBase = count($keys) + $totals['without_email'];
        $ranked = collect($merged)->values();
        $topRevenue = $ranked->sortByDesc('revenue')->take(10)->values()->all();
        $topProfit = $ranked->filter(fn ($r) => $r['nights'] > 0)->sortByDesc('revenue_per_night')->take(10)->values()->all();
        $geoRows = collect($geo)->sortByDesc('customers')->values()->all();

        $continents = [];
        foreach ($geoRows as $g) {
            $c = $g['continent'] ?: 'Inconnu';
            $continents[$c] = ($continents[$c] ?? 0) + $g['customers'];
        }
        arsort($continents);

        $international = max(0, $totals['with_country'] - $totals['domestic']);

        return [
            'period' => $period,
            'currency' => 'XAF',
            'home_country' => $home,
            'totals' => [
                'customers' => $customerBase,
                'new' => $totals['new'],
                'revenue' => $totals['revenue'],
                'repeat_rate' => $totals['stayed'] > 0 ? round($totals['repeat'] / $totals['stayed'] * 100, 1) : 0.0,
                'avg_ltv' => $customerBase > 0 ? intdiv($totals['ltv_sum'], $customerBase) : 0,
                'avg_basket' => $totals['stays'] > 0 ? intdiv($totals['revenue'], $totals['stays']) : 0,
                'international_share' => $totals['with_country'] > 0 ? round($international / $totals['with_country'] * 100, 1) : 0.0,
                'countries' => count($geoRows),
                'country_completeness' => $totals['raw_customers'] > 0 ? round($totals['with_country'] / $totals['raw_customers'] * 100, 1) : 0.0,
            ],
            'top_revenue' => $topRevenue,
            'top_profitable' => $topProfit,
            'rfm' => $rfm,
            'geo' => $geoRows,
            'continents' => $continents,
            'unreachable' => $unreachable,
            'count' => $tenants->count() - count($unreachable),
            'generated_at' => now()->format('H:i:s'),
        ];
    }

    /**
     * Rapport financier consolidé exact (caisses, créances, dettes, trésorerie, dépenses).
     */
    public function financeReport(Collection $tenants, string $period, ?string $from = null, ?string $to = null): array
    {
        $query = $this->queryParams($period, $from, $to);
        $establishments = [];
        $unreachable = [];
        $methods = [];
        $expenseItems = [];
        $cashSessions = [];
        $receivables = [];
        $payables = [];
        $treasuryAccounts = [];
        $rangeLabel = '';

        $totals = [
            'revenue' => ['hotel' => 0, 'restaurant' => 0, 'shop' => 0, 'banquet' => 0, 'total' => 0],
            'collected' => 0,
            'invoiced' => 0,
            'paid' => 0,
            'due' => 0,
            'receivables_due' => 0,
            'payables_due' => 0,
            'treasury_total' => 0,
            'expenses' => 0,
            'cash_disbursements' => 0,
            'accounting_expenses' => 0,
            'supplier_invoices' => 0,
            'net' => 0,
            'cash_discrepancy' => 0,
        ];

        foreach ($tenants as $tenant) {
            $f = $this->fetch($tenant, 'finance', $query);
            if ($f === null) {
                $unreachable[] = $tenant->name;

                continue;
            }

            if ($rangeLabel === '' && ! empty($f['range_label'])) {
                $rangeLabel = (string) $f['range_label'];
            }

            $rev = $f['revenue'] ?? [];
            $inv = $f['invoices'] ?? [];
            $exp = $f['expenses'] ?? [];
            $rec = $f['receivables'] ?? [];
            $pay = $f['supplier_payables'] ?? [];
            $tre = $f['treasury'] ?? [];
            $collected = collect($f['payment_methods'] ?? [])->sum('total');

            $totals['revenue']['hotel'] += (int) ($rev['hotel'] ?? 0);
            $totals['revenue']['restaurant'] += (int) ($rev['restaurant'] ?? 0);
            $totals['revenue']['shop'] += (int) ($rev['shop'] ?? 0);
            $totals['revenue']['banquet'] += (int) ($rev['banquet'] ?? 0);
            $totals['revenue']['total'] += (int) ($rev['total'] ?? 0);
            $totals['collected'] += (int) $collected;
            $totals['invoiced'] += (int) ($inv['total_invoiced'] ?? 0);
            $totals['paid'] += (int) ($inv['total_paid'] ?? 0);
            $totals['due'] += (int) ($inv['total_due'] ?? 0);
            $totals['receivables_due'] += (int) ($rec['total_due'] ?? $inv['total_due'] ?? 0);
            $totals['payables_due'] += (int) ($pay['total_due'] ?? 0);
            $totals['treasury_total'] += (int) ($tre['total'] ?? 0);
            $totals['expenses'] += (int) ($exp['total'] ?? 0);
            $totals['cash_disbursements'] += (int) ($exp['cash_disbursements_total'] ?? ($exp['total'] ?? 0));
            $totals['accounting_expenses'] += (int) ($exp['accounting_expenses_total'] ?? 0);
            $totals['supplier_invoices'] += (int) ($exp['supplier_invoices_total'] ?? 0);
            $totals['net'] += (int) ($f['net'] ?? 0);
            $totals['cash_discrepancy'] += (int) ($f['cash']['total_discrepancy'] ?? 0);

            foreach (($f['payment_methods'] ?? []) as $m) {
                $key = $m['method'] ?? 'autre';
                $methods[$key]['method'] = $key;
                $methods[$key]['count'] = ($methods[$key]['count'] ?? 0) + (int) ($m['count'] ?? 0);
                $methods[$key]['total'] = ($methods[$key]['total'] ?? 0) + (int) ($m['total'] ?? 0);
            }

            foreach (($exp['items'] ?? []) as $item) {
                $expenseItems[] = array_merge($item, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                ]);
            }

            foreach (($f['cash_sessions'] ?? []) as $cs) {
                $cashSessions[] = array_merge($cs, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                ]);
            }

            foreach (($rec['items'] ?? []) as $ri) {
                $receivables[] = array_merge($ri, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                ]);
            }

            foreach (($pay['items'] ?? []) as $pi) {
                $payables[] = array_merge($pi, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                ]);
            }

            foreach (($tre['accounts'] ?? []) as $ta) {
                $treasuryAccounts[] = array_merge($ta, [
                    'tenant_id' => $tenant->id,
                    'establishment' => $tenant->name,
                ]);
            }

            $establishments[] = [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'revenue' => (int) ($rev['total'] ?? 0),
                'collected' => (int) $collected,
                'invoiced' => (int) ($inv['total_invoiced'] ?? 0),
                'paid' => (int) ($inv['total_paid'] ?? 0),
                'due' => (int) ($inv['total_due'] ?? 0),
                'receivables_due' => (int) ($rec['total_due'] ?? 0),
                'payables_due' => (int) ($pay['total_due'] ?? 0),
                'treasury_total' => (int) ($tre['total'] ?? 0),
                'expenses' => (int) ($exp['total'] ?? 0),
                'net' => (int) ($f['net'] ?? 0),
                'cash_gap' => (int) ($f['cash']['total_discrepancy'] ?? 0),
            ];
        }

        usort($establishments, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $paymentMethods = collect($methods)->sortByDesc('total')->values()->all();
        usort($expenseItems, fn ($a, $b) => ($b['amount'] ?? 0) <=> ($a['amount'] ?? 0));
        usort($receivables, fn ($a, $b) => ($b['due'] ?? 0) <=> ($a['due'] ?? 0));
        usort($payables, fn ($a, $b) => ($b['balance_due'] ?? 0) <=> ($a['balance_due'] ?? 0));

        return [
            'period' => $period,
            'range_label' => $rangeLabel,
            'currency' => 'XAF',
            'totals' => $totals,
            'payment_methods' => $paymentMethods,
            'establishments' => $establishments,
            'expenses' => $expenseItems,
            'cash_sessions' => $cashSessions,
            'receivables' => $receivables,
            'supplier_payables' => $payables,
            'treasury_accounts' => $treasuryAccounts,
            'unreachable' => $unreachable,
            'count' => count($establishments),
            'generated_at' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * Contrôle d'exploitation consolidé (écarts de caisse, gratuités, annulations, stock, AuditLog).
     */
    public function control(Collection $tenants, string $period, ?string $from = null, ?string $to = null): array
    {
        $query = $this->queryParams($period, $from, $to);
        $unreachable = [];
        $cashDiscrepancies = [];
        $complimentary = [];
        $cancellations = [];
        $lowStock = [];
        $auditLogs = [];
        $receivables = [];
        $payables = [];
        $rangeLabel = '';

        foreach ($tenants as $tenant) {
            $data = $this->fetch($tenant, 'control', $query);
            if ($data === null) {
                $unreachable[] = $tenant->name;

                continue;
            }

            if ($rangeLabel === '' && ! empty($data['range_label'])) {
                $rangeLabel = (string) $data['range_label'];
            }

            $tag = ['tenant_id' => $tenant->id, 'establishment' => $tenant->name, 'slug' => $tenant->slug];

            foreach (($data['cash_discrepancies'] ?? []) as $r) {
                $cashDiscrepancies[] = array_merge($r, $tag);
            }
            foreach (($data['complimentary'] ?? []) as $r) {
                $complimentary[] = array_merge($r, $tag);
            }
            foreach (($data['cancellations'] ?? []) as $r) {
                $cancellations[] = array_merge($r, $tag);
            }
            foreach (($data['low_stock'] ?? []) as $r) {
                $lowStock[] = array_merge($r, $tag);
            }
            foreach (($data['audit_logs'] ?? []) as $r) {
                $auditLogs[] = array_merge($r, $tag);
            }
            foreach (($data['receivables']['items'] ?? []) as $r) {
                $receivables[] = array_merge($r, $tag);
            }
            foreach (($data['supplier_payables']['items'] ?? []) as $r) {
                $payables[] = array_merge($r, $tag);
            }
        }

        return [
            'period' => $period,
            'range_label' => $rangeLabel,
            'currency' => 'XAF',
            'cash_discrepancies' => $cashDiscrepancies,
            'complimentary' => $complimentary,
            'cancellations' => $cancellations,
            'low_stock' => $lowStock,
            'audit_logs' => $auditLogs,
            'receivables' => $receivables,
            'supplier_payables' => $payables,
            'unreachable' => $unreachable,
            'counts' => [
                'cash_discrepancies' => count($cashDiscrepancies),
                'complimentary' => count($complimentary),
                'cancellations' => count($cancellations),
                'low_stock' => count($lowStock),
                'receivables' => count($receivables),
                'supplier_payables' => count($payables),
            ],
            'generated_at' => now()->format('H:i:s'),
        ];
    }

    private function trend(int $current, int $previous): array
    {
        if ($previous <= 0) {
            return ['pct' => $current > 0 ? 100.0 : 0.0, 'direction' => $current > 0 ? 'up' : 'flat'];
        }

        $pct = round(($current - $previous) / $previous * 100, 1);

        return [
            'pct' => abs($pct),
            'direction' => $pct > 0.5 ? 'up' : ($pct < -0.5 ? 'down' : 'flat'),
        ];
    }
}
