<?php

use App\Models\AuditLog;
use App\Models\OwnerInterpellation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BusinessReportExporter;
use App\Services\BusinessReportingClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function cockpitOwner(array $overrides = []): User
{
    return User::factory()->create(array_merge([
        'name' => 'Jean-Marc Fongang',
        'email' => 'owner-'.random_int(1, 999999).'@example.com',
        'role' => User::ROLE_OWNER,
        'is_active' => true,
    ], $overrides));
}

function cockpitTenant(User $owner, string $name = 'Hôtel Zingana'): Tenant
{
    return Tenant::create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.random_int(1, 99999),
        'db_name' => 'db_'.random_int(1000, 99999),
        'owner_id' => $owner->id,
        'is_active' => true,
        'currency' => 'XAF',
        'provisioned_at' => now(),
        'docker_app_container' => 'wetchah_'.random_int(1000, 99999),
    ]);
}

function fakeTenantReportingPayload(int $hotelCents = 123456): void
{
    config(['provisioning.reporting_secret' => 'cockpit-test-secret']);

    $totalRevenue = $hotelCents + 160000;

    Http::fake([
        '*/api/reporting/summary*' => Http::response([
            'status' => 'ok',
            'currency' => 'XAF',
            'range_label' => '01/12/2026 — 16/12/2026',
            'revenue' => [
                'hotel' => $hotelCents,
                'restaurant' => 50000,
                'shop' => 35000,
                'banquet' => 75000,
                'total' => $totalRevenue,
            ],
            'revenue_previous' => ['total' => 200000],
            'expenses_total' => 80000,
            'net' => $totalRevenue - 80000,
            'receivables_due' => 42000,
            'payables_due' => 19500,
            'treasury_total' => 950000,
            'occupancy' => [
                'rooms_total' => 20,
                'rooms_occupied' => 14,
                'available_nights' => 320,
                'sold_nights' => 220,
                'rate' => 70.0,
                'period_rate' => 68.8,
                'adr' => 4500000,
                'revpar' => 3093750,
            ],
            'bookings' => ['total' => 38],
            'staff' => ['total' => 18],
            'cash' => ['total_discrepancy' => -2500, 'sessions_with_gap' => 1],
            'alerts_count' => 1,
        ], 200),
        '*/api/reporting/alerts*' => Http::response([
            'status' => 'ok',
            'alerts' => [
                ['severity' => 'high', 'type' => 'cash_discrepancy', 'message' => 'Écart de caisse -2 500 FCFA'],
            ],
        ], 200),
        '*/api/reporting/finance*' => Http::response([
            'status' => 'ok',
            'currency' => 'XAF',
            'range_label' => '01/12/2026 — 16/12/2026',
            'revenue' => [
                'hotel' => $hotelCents,
                'restaurant' => 50000,
                'shop' => 35000,
                'banquet' => 75000,
                'total' => $totalRevenue,
            ],
            'expenses' => [
                'total' => 80000,
                'cash_disbursements_total' => 20000,
                'accounting_expenses_total' => 30000,
                'supplier_invoices_total' => 30000,
                'items' => [
                    ['source' => 'Caisse', 'amount' => 20000, 'reason' => 'Carburant groupe', 'user' => 'Paul', 'module' => 'Caisse', 'at' => '2026-12-10'],
                ],
            ],
            'net' => $totalRevenue - 80000,
            'invoices' => [
                'total_invoiced' => $totalRevenue,
                'total_paid' => $totalRevenue - 42000,
                'total_due' => 42000,
            ],
            'receivables' => [
                'total_due' => 42000,
                'items' => [
                    ['number' => 'FAC-001', 'client' => 'Entreprise ABC', 'due' => 42000, 'due_date' => '2026-12-20'],
                ],
            ],
            'supplier_payables' => [
                'total_due' => 19500,
                'items' => [
                    ['number' => 'FOUR-009', 'supplier' => 'Boucherie Akwa', 'balance_due' => 19500, 'due_date' => '2026-12-18'],
                ],
            ],
            'treasury' => [
                'total' => 950000,
                'accounts' => [
                    ['code' => '521100', 'label' => 'Banque Afriland', 'balance' => 700000],
                    ['code' => '571100', 'label' => 'Caisse principale', 'balance' => 250000],
                ],
            ],
            'payment_methods' => [
                ['method' => 'Espèces', 'count' => 10, 'total' => 180000],
            ],
            'cash' => ['total_discrepancy' => -2500],
            'cash_sessions' => [
                ['module' => 'Réception', 'user' => 'Pauline', 'discrepancy' => -2500, 'closed_at' => '2026-12-15'],
            ],
        ], 200),
        '*/api/reporting/control*' => Http::response([
            'status' => 'ok',
            'range_label' => '01/12/2026 — 16/12/2026',
            'cash_discrepancies' => [
                ['session_id' => 12, 'module' => 'Réception', 'cashier' => 'Pauline M.', 'expected_amount' => 100000, 'actual_amount' => 97500, 'discrepancy' => -2500, 'closed_at' => '2026-12-15 21:00'],
            ],
            'complimentary' => [
                ['code' => 'RES-901', 'guest' => 'Invité VIP', 'room' => 'Suite 101', 'reason' => 'Accord direction', 'estimated_value' => 65000],
            ],
            'cancellations' => [
                ['code' => 'RES-902', 'guest' => 'M. Kouam', 'reason' => 'No-show', 'amount' => 35000, 'cancelled_at' => '2026-12-14'],
            ],
            'low_stock' => [
                ['product' => 'Eau minérale 1.5L', 'stock' => 4, 'threshold' => 12, 'unit' => 'packs'],
            ],
            'audit_logs' => [
                ['action' => 'remise_exceptionnelle', 'actor' => 'Réceptionniste', 'description' => 'Remise 25%', 'created_at' => '2026-12-15 18:12'],
            ],
            'receivables' => [
                'items' => [['number' => 'FAC-001', 'client' => 'Entreprise ABC', 'due' => 42000]],
            ],
            'supplier_payables' => [
                'items' => [['number' => 'FOUR-009', 'supplier' => 'Boucherie Akwa', 'balance_due' => 19500]],
            ],
        ], 200),
    ]);
}

test('only owner role can access business cockpit and control endpoints', function () {
    $techAdmin = User::factory()->create([
        'role' => User::ROLE_TECH_ADMIN,
        'is_active' => true,
    ]);

    $this->actingAs($techAdmin)
        ->get(route('business.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(403);

    $this->actingAs($techAdmin)
        ->get(route('business.control'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(403);

    $this->actingAs($techAdmin)
        ->getJson(route('business.control.data'))
        ->assertStatus(403);

    $this->actingAs($techAdmin)
        ->getJson(route('business.interpellations.index'))
        ->assertStatus(403);
});

test('owner cockpit views render exact kpi legends and control workspace', function () {
    $owner = cockpitOwner();
    $tenant = cockpitTenant($owner, 'Hôtel Zingana');
    fakeTenantReportingPayload();

    $dashboardResponse = $this->actingAs($owner)->get(route('business.dashboard'));
    $dashboardResponse->assertOk();
    $dashboardResponse->assertSee("Vue d'ensemble", false);
    $dashboardResponse->assertSee('Contrôle &amp; Interpellations', false);
    $dashboardResponse->assertSee('aria-label="Légende :', false);

    $controlResponse = $this->actingAs($owner)->get(route('business.control'));
    $controlResponse->assertOk();
    $controlResponse->assertSee('Contrôle &amp; Interpellations', false);

    $showResponse = $this->actingAs($owner)->get(route('business.establishments.show', $tenant));
    $showResponse->assertOk();
    $showResponse->assertSee('Hôtel Zingana');
    $showResponse->assertSee('Interpeller le directeur');
    $showResponse->assertSee('aria-label="Légende :', false);
});

test('business overview, report and control endpoints preserve exact centimes and aggregate anomalies', function () {
    $owner = cockpitOwner();
    $tenant = cockpitTenant($owner, 'Hôtel Zingana');
    fakeTenantReportingPayload(123456);

    $overview = $this->actingAs($owner)
        ->getJson(route('business.overview.data', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-16']));

    $overview->assertOk();
    $overview->assertJsonPath('totals.revenue.hotel', 123456);
    $overview->assertJsonPath('totals.revenue.banquet', 75000);
    $overview->assertJsonPath('totals.treasury_total', 950000);
    $overview->assertJsonPath('totals.receivables_due', 42000);
    $overview->assertJsonPath('totals.payables_due', 19500);
    $overview->assertJsonPath('establishments.0.adr', 4500000);

    $control = $this->actingAs($owner)
        ->getJson(route('business.control.data', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-16']));

    $control->assertOk();
    $control->assertJsonPath('counts.cash_discrepancies', 1);
    $control->assertJsonPath('counts.complimentary', 1);
    $control->assertJsonPath('counts.cancellations', 1);
    $control->assertJsonPath('counts.low_stock', 1);
    $control->assertJsonPath('cash_discrepancies.0.discrepancy', -2500);
    $control->assertJsonPath('audit_logs.0.action', 'remise_exceptionnelle');

    $finance = $this->actingAs($owner)
        ->getJson(route('business.establishments.finance-data', ['tenant' => $tenant->id, 'period' => 'month']));

    $finance->assertOk();
    $finance->assertJsonPath('finance.revenue.total', 283456);
    $finance->assertJsonPath('finance.receivables.total_due', 42000);
    $finance->assertJsonPath('finance.supplier_payables.total_due', 19500);
});

test('owner cannot view finance or create interpellations for another owners tenant', function () {
    $ownerA = cockpitOwner(['name' => 'Propriétaire A']);
    $ownerB = cockpitOwner(['name' => 'Propriétaire B']);
    $tenantB = cockpitTenant($ownerB, 'Résidence B');

    $this->actingAs($ownerA)
        ->get(route('business.establishments.show', $tenantB))
        ->assertStatus(403);

    $this->actingAs($ownerA)
        ->postJson(route('business.interpellations.store'), [
            'tenant_id' => $tenantB->id,
            'title' => 'Écart suspect',
            'note' => 'Tentative inter-propriétaire',
        ])
        ->assertStatus(403);
});

test('owner can create filter close and delete interpellations with audit logging', function () {
    $owner = cockpitOwner();
    $otherOwner = cockpitOwner();
    $tenant = cockpitTenant($owner, 'Hôtel Zingana');

    $createResponse = $this->actingAs($owner)->postJson(route('business.interpellations.store'), [
        'tenant_id' => $tenant->id,
        'title' => 'Écart caisse réception du 15/12',
        'director_name' => 'Directeur Général',
        'category' => 'caisse',
        'metric_label' => 'Écart caisse',
        'captured_amount' => -2500,
        'period_label' => '01/12/2026 - 16/12/2026',
        'note' => 'Justification manquante sur la session #12 (-2 500 FCFA).',
        'adjustment_proposal' => 'Exiger une pièce signée avant clôture de caisse.',
    ]);

    $createResponse->assertCreated();
    $createResponse->assertJsonPath('item.status', OwnerInterpellation::STATUS_OPEN);
    $createResponse->assertJsonPath('item.captured_amount', -2500);

    $interpellationId = $createResponse->json('item.id');

    $this->actingAs($otherOwner)
        ->patchJson(route('business.interpellations.update', $interpellationId), [
            'status' => OwnerInterpellation::STATUS_CLOSED,
        ])
        ->assertStatus(403);

    $updateResponse = $this->actingAs($owner)
        ->patchJson(route('business.interpellations.update', $interpellationId), [
            'status' => OwnerInterpellation::STATUS_CLOSED,
            'resolution_note' => 'Justificatif reçu et validé par le contrôle de gestion.',
        ]);

    $updateResponse->assertOk();
    $updateResponse->assertJsonPath('item.status', OwnerInterpellation::STATUS_CLOSED);
    expect($updateResponse->json('item.closed_at'))->not->toBeNull();

    $listClosed = $this->actingAs($owner)
        ->getJson(route('business.interpellations.index', [
            'tenant_id' => $tenant->id,
            'status' => OwnerInterpellation::STATUS_CLOSED,
        ]));

    $listClosed->assertOk();
    $listClosed->assertJsonCount(1, 'items');
    $listClosed->assertJsonPath('open_count', 0);

    $this->actingAs($owner)
        ->deleteJson(route('business.interpellations.destroy', $interpellationId))
        ->assertOk();

    expect(OwnerInterpellation::find($interpellationId))->toBeNull();
    expect(AuditLog::where('event_type', 'owner_interpellation_created')->exists())->toBeTrue();
});

test('excel exporter and pdf report preserve exact decimals and new financial sheets', function () {
    $owner = cockpitOwner();
    $tenant = cockpitTenant($owner, 'Hôtel Zingana');
    fakeTenantReportingPayload(123456);

    $report = app(BusinessReportingClient::class)->financeReport(collect([$tenant]), 'month');

    $spreadsheet = (new BusinessReportExporter)->excel($report);
    $sheetNames = $spreadsheet->getSheetNames();
    expect($sheetNames)->toContain('Résumé');
    expect($sheetNames)->toContain('Par établissement');
    expect($sheetNames)->toContain('Méthodes de paiement');
    expect($sheetNames)->toContain('Dépenses');

    $summarySheet = $spreadsheet->getSheetByName('Résumé');
    expect((float) $summarySheet->getCell('B6')->getValue())->toBe(1234.56);

    $pdfHtml = view('admin.business.report-pdf', [
        'ownerName' => $owner->name,
        'report' => $report,
    ])->render();

    expect($pdfHtml)->toContain('Hôtel Zingana');
    expect($pdfHtml)->toContain('1 234,56');
    expect($pdfHtml)->toContain('Banquets');
});
