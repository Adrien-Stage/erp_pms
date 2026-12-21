<?php

namespace Demo\Seeders;

use Demo\Registre;
use Demo\Support\DemoContext;

/**
 * Achats, Économat & Gestion complète des stocks (multi-mois) :
 * - Fournisseurs, catégories, zones de stockage, unités, articles & tarification
 * - Demandes d'achat -> Bons de commande -> Bons de réception -> Lots périssables & factures fournisseurs
 * - Demandes au magasin (DA/DM), bons de transfert, sorties hors établissement et inventaires physiques
 * - Cas limites (articles sous seuil / rupture)
 *
 * Montants en centimes FCFA.
 */
class ProcurementStockSeeder extends AbstractModuleSeeder
{
    private const UNITE_MAP = [
        'L' => 'L', 'kg' => 'kg', 'g' => 'g', 'bouteille' => 'btl',
        'carton' => 'ctn', 'boîte' => 'bte', 'paquet' => 'pqt', 'pièce' => 'pcs',
        'flacon' => 'flc', 'rouleau' => 'rlx', 'sachet' => 'sch', 'pack' => 'pck',
        'bidon' => 'bdn', 'paire' => 'paire', 'jeu' => 'jeu', 'tube' => 'tube',
        'sac' => 'sac', 'pot' => 'pot', 'plateau' => 'plateau', 'canette' => 'can',
    ];

    /** @var array<string, string>|null */
    private ?array $unitesConnues = null;

    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Achats, économat, réceptions, lots, transferts & inventaires';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $o = $this->data['operations'] ?? [];
        $crees = 0;

        // 1. Fournisseurs
        $suppliersByName = [];
        if ($this->tableExists('suppliers')) {
            foreach ($o['suppliers'] ?? [] as $rang => $f) {
                $id = $this->findId('suppliers', ['name' => $f['name']]);
                if ($id === null) {
                    $id = $this->insert('suppliers', array_merge([
                        'name' => $f['name'],
                        'code' => 'DEMO-F'.str_pad((string) ($rang + 1), 3, '0', STR_PAD_LEFT),
                        'category' => $f['category'] ?? null,
                        'contact_name' => $f['contact'] ?? null,
                        'email' => $f['email'] ?? null,
                        'phone' => $f['phone'] ?? null,
                        'address' => $f['address'] ?? ($f['city'] ?? null),
                        'is_active' => true,
                    ], $this->timestamps()));
                    $crees++;
                } elseif (Registre::contient($this->pdo, 'suppliers', $id)) {
                    $this->pdo->prepare('UPDATE suppliers SET category = ? WHERE id = ?')->execute([$f['category'] ?? null, $id]);
                }
                $suppliersByName[$f['name']] = $id;
                $ctx->supplierIds[] = $id;
            }
        }

        if (! $this->tableExists('stock_items')) {
            return $crees;
        }

        // 2. Catégories et zones de stockage
        $familles = [];
        foreach ($o['stock_categories'] ?? [] as $rang => $cat) {
            $avant = $this->findId('stock_categories', ['name' => $cat['name']]);
            $familles[$cat['name']] = $this->insertOnce(
                'stock_categories',
                ['name' => $cat['name']],
                array_merge(['sort_order' => $rang, 'is_active' => true], $this->timestamps())
            );
            if ($avant === null) {
                $crees++;
            }
        }

        $zoneDeFamille = [];
        if ($this->tableExists('storage_zones')) {
            foreach ($o['storage_zones'] ?? [] as $rang => $zone) {
                $avant = $this->findId('storage_zones', ['name' => $zone['name']]);
                $zoneId = $avant ?? $this->insert('storage_zones', array_merge(
                    ['name' => $zone['name'], 'sort_order' => $rang, 'is_active' => true],
                    $this->timestamps()
                ));
                foreach ($zone['categories'] as $famille) {
                    $zoneDeFamille[$famille] = $zoneId;
                }
                if ($avant === null) {
                    $crees++;
                }
            }
        }

        // 3. Articles en stock (DEMO-S0001..), mouvements d'ouverture & tarification fournisseur
        $openAt = $ctx->timeline->start->format('Y-m-d 08:00:00');
        $storekeeperId = $this->userIdByEmail('emmanuel.kamga@'.StaffSeeder::DOMAINE) ?? $this->anyUserId();
        $purchaserId = $this->userIdByEmail('gaston.ewane@'.StaffSeeder::DOMAINE) ?? $storekeeperId;
        $financeId = $this->userIdByEmail('jean-paul.mbida@'.StaffSeeder::DOMAINE) ?? $storekeeperId;

        foreach ($o['stock_items'] ?? [] as $rang => $article) {
            $tarifs = array_values(array_filter(
                $article['suppliers'] ?? [],
                fn (array $t) => isset($suppliersByName[$t[0]])
            ));
            $existant = $this->findId('stock_items', ['name' => $article['name']]);
            $prixCentimes = (int) round((int) $article['price'] * $ctx->priceFactor()) * 100;
            $qteStock = isset($article['stock']) ? (float) $article['stock'] : (float) ($article['min'] * 2);
            $unite = $this->unite($article['unit']);
            $catId = (int) ($familles[$article['category']] ?? 0);

            if ($existant !== null) {
                if (Registre::contient($this->pdo, 'stock_items', $existant)) {
                    $this->tarifs($existant, $tarifs, $suppliersByName);
                    $this->pdo->prepare(
                        'UPDATE stock_items
                         SET stock_category_id = COALESCE(stock_category_id, ?),
                             storage_zone_id   = COALESCE(storage_zone_id, ?),
                             average_cost      = CASE WHEN average_cost > 0 AND average_cost < 50000 THEN ? ELSE average_cost END,
                             last_purchase_price = CASE WHEN last_purchase_price > 0 AND last_purchase_price < 50000 THEN ? ELSE last_purchase_price END
                         WHERE id = ?'
                    )->execute([
                        $catId ?: null,
                        $zoneDeFamille[$article['category']] ?? null,
                        $prixCentimes,
                        $prixCentimes,
                        $existant,
                    ]);
                }
                $ctx->stockItems[] = [
                    'id' => $existant,
                    'name' => $article['name'],
                    'reference' => 'DEMO-S'.str_pad((string) ($rang + 1), 4, '0', STR_PAD_LEFT),
                    'unit' => $unite,
                    'cost_cents' => $prixCentimes,
                    'stock' => $qteStock,
                    'min' => (float) $article['min'],
                    'category_id' => $catId,
                ];

                continue;
            }

            $ref = 'DEMO-S'.str_pad((string) ($rang + 1), 4, '0', STR_PAD_LEFT);
            $itemId = $this->insert('stock_items', array_merge([
                'stock_category_id' => $catId ?: null,
                'storage_zone_id' => $zoneDeFamille[$article['category']] ?? null,
                'name' => $article['name'],
                'reference' => $ref,
                'unit' => $unite,
                'current_stock' => $qteStock,
                'min_stock' => $article['min'],
                'average_cost' => $prixCentimes,
                'last_purchase_price' => $prixCentimes,
                'supplier_id' => isset($tarifs[0]) ? $suppliersByName[$tarifs[0][0]] : null,
                'is_active' => true,
            ], $this->timestamps($openAt)));

            $this->tarifs($itemId, $tarifs, $suppliersByName);
            $crees++;

            if ($qteStock > 0 && $this->tableExists('stock_movements')) {
                $this->insert('stock_movements', array_merge([
                    'stock_item_id' => $itemId,
                    'type' => 'in',
                    'quantity' => $qteStock,
                    'stock_after' => $qteStock,
                    'unit_cost' => $prixCentimes,
                    'source_type' => 'opening',
                    'reason' => '[demo] Stock initial d\'ouverture',
                    'user_id' => $storekeeperId,
                    'occurred_at' => $openAt,
                ], $this->timestamps($openAt)));
                $crees++;
            }

            $ctx->stockItems[] = [
                'id' => $itemId,
                'name' => $article['name'],
                'reference' => $ref,
                'unit' => $unite,
                'cost_cents' => $prixCentimes,
                'stock' => $qteStock,
                'min' => (float) $article['min'],
                'category_id' => $catId,
            ];
        }

        // 4. Dépôts de service (service_stores) strictement filtrés par modules actifs
        $crees += $this->seedServiceStores($o, $ctx);

        // 5. Chaîne mensuelle Achats (DA -> BC -> BR -> Lots -> Factures fournisseurs)
        $crees += $this->seedMonthlyProcurement($ctx, $suppliersByName, $purchaserId, $storekeeperId, $financeId);

        // 6. Demandes magasin (DM), transferts (BT), sorties hors établissement (BSE) & inventaires (INV)
        $crees += $this->seedStoreOperations($ctx, $storekeeperId, $financeId);

        return $crees;
    }

    private function seedServiceStores(array $o, DemoContext $ctx): int
    {
        if (! $this->tableExists('service_stores')) {
            return 0;
        }

        $crees = 0;
        $hasResto = $ctx->hasModule('restaurant') && (int) ($ctx->config['restaurants_count'] ?? 0) > 0;
        $hasShop = $ctx->hasModule('shop') && (int) ($ctx->config['shops_count'] ?? 0) > 0;
        $hasHk = $ctx->hasModule('housekeeping');

        foreach ($o['service_stores'] ?? [] as $rang => $store) {
            $dept = $store['department'] ?? 'economat';
            if ($dept === 'restaurant' && ! $hasResto) {
                continue;
            }
            if ($dept === 'boutique' && ! $hasShop) {
                continue;
            }
            if ($dept === 'housekeeping' && ! $hasHk) {
                continue;
            }

            $storeId = $this->findId('service_stores', ['name' => $store['name']]);
            if ($storeId === null) {
                $storeId = $this->insert('service_stores', array_merge([
                    'name' => $store['name'],
                    'department' => $dept,
                    'is_active' => true,
                    'sort_order' => $rang,
                ], $this->timestamps()));
                $crees++;
            }
            $ctx->serviceStoreIds[$store['name']] = $storeId;
        }

        return $crees;
    }

    private function seedMonthlyProcurement(
        DemoContext $ctx,
        array $suppliersByName,
        ?int $purchaserId,
        ?int $storekeeperId,
        ?int $financeId,
    ): int {
        if ($ctx->stockItems === [] || $suppliersByName === []) {
            return 0;
        }

        $crees = 0;
        $rng = $ctx->rng;
        $months = $ctx->timeline->months();
        $seq = 1;
        $supplierIds = array_values($suppliersByName);
        $hasReceipts = $this->tableExists('goods_receipts') && $this->tableExists('goods_receipt_lines');
        $hasLots = $this->tableExists('stock_lots');
        $hasSupplierInvoices = $this->tableExists('supplier_invoices');

        foreach ($months as $mIdx => $m) {
            $cyclesInMonth = max(1, min(3, (int) round($ctx->totalRoomsConfigured() / 20)));
            for ($c = 0; $c < $cyclesInMonth; $c++) {
                $dayOffset = $rng->int(0, max(0, $m['days'] - 1));
                $reqDate = $m['start']->addDays($dayOffset);
                $isCurrentMonthLast = ($mIdx === count($months) - 1) && ($c === $cyclesInMonth - 1);
                $tag = sprintf('%s-%02d', $reqDate->format('Ym'), $seq++);

                // Demande d'achat
                $pickedItems = [];
                $itemCount = min(4, count($ctx->stockItems));
                for ($k = 0; $k < $itemCount; $k++) {
                    $pickedItems[] = $ctx->stockItems[($seq + $k * 5) % count($ctx->stockItems)];
                }

                $daNum = 'DA-DEMO-'.$tag;
                if ($this->tableExists('purchase_requests') && $this->findId('purchase_requests', ['number' => $daNum]) === null) {
                    $daStatus = $isCurrentMonthLast ? 'pending' : 'converted';
                    $estTotal = 0;
                    foreach ($pickedItems as $pi) {
                        $estTotal += $pi['cost_cents'] * $rng->int(5, 20);
                    }

                    $reqId = $this->insert('purchase_requests', array_merge([
                        'number' => $daNum,
                        'department' => $ctx->hasModule('restaurant') && $rng->chance(0.5) ? 'cuisine' : 'economat',
                        'priority' => $rng->chance(0.2) ? 'urgent' : 'normal',
                        'status' => $daStatus,
                        'purpose' => "Réapprovisionnement mensuel {$m['label']}",
                        'total_estimated_amount' => $estTotal,
                        'requested_by' => $storekeeperId,
                        'reviewed_by' => $daStatus === 'pending' ? null : $financeId,
                        'reviewed_at' => $daStatus === 'pending' ? null : $reqDate->format('Y-m-d 15:00:00'),
                    ], $this->timestamps($reqDate->format('Y-m-d 09:30:00'))));
                    $crees++;

                    if ($this->tableExists('purchase_request_lines')) {
                        foreach ($pickedItems as $pi) {
                            $qty = $rng->int(5, 20);
                            $this->insert('purchase_request_lines', array_merge([
                                'purchase_request_id' => $reqId,
                                'stock_item_id' => $pi['id'],
                                'quantity_requested' => $qty,
                                'estimated_unit_price' => $pi['cost_cents'],
                            ], $this->timestamps($reqDate->format('Y-m-d 09:30:00'))));
                            $crees++;
                        }
                    }
                } else {
                    $reqId = null;
                }

                // Bon de commande + réception pour les cycles validés
                $bcNum = 'BC-DEMO-'.$tag;
                if ($this->tableExists('purchase_orders') && $this->findId('purchase_orders', ['number' => $bcNum]) === null) {
                    $supplierId = $supplierIds[($seq + $c) % count($supplierIds)];
                    $bcStatus = $isCurrentMonthLast ? ($rng->chance(0.5) ? 'sent' : 'draft') : 'received';
                    $poDate = $reqDate->addDays(min(1, max(0, (int) $reqDate->diffInDays($m['end']))));
                    $poTotal = 0;
                    $poLinesData = [];

                    foreach ($pickedItems as $pi) {
                        $qty = $rng->int(6, 24);
                        $lineTotal = $pi['cost_cents'] * $qty;
                        $poTotal += $lineTotal;
                        $poLinesData[] = ['item' => $pi, 'qty' => $qty, 'unit_price' => $pi['cost_cents'], 'total' => $lineTotal];
                    }

                    $poId = $this->insert('purchase_orders', array_merge([
                        'purchase_request_id' => $reqId,
                        'number' => $bcNum,
                        'supplier_id' => $supplierId,
                        'status' => $bcStatus,
                        'expected_at' => $poDate->addDays(2)->toDateString(),
                        'sent_at' => in_array($bcStatus, ['sent', 'received'], true) ? $poDate->format('Y-m-d 11:00:00') : null,
                        'received_at' => $bcStatus === 'received' ? $poDate->format('Y-m-d 16:00:00') : null,
                        'total_amount' => $poTotal,
                        'notes' => "[demo] Commande fournisseur {$m['label']}",
                        'created_by' => $purchaserId,
                        'received_by' => $bcStatus === 'received' ? $storekeeperId : null,
                    ], $this->timestamps($poDate->format('Y-m-d 10:30:00'))));
                    $crees++;

                    $insertedPoLines = [];
                    if ($this->tableExists('purchase_order_lines')) {
                        foreach ($poLinesData as $pl) {
                            $plId = $this->insert('purchase_order_lines', array_merge([
                                'purchase_order_id' => $poId,
                                'stock_item_id' => $pl['item']['id'],
                                'item_name' => $pl['item']['name'],
                                'unit' => $pl['item']['unit'],
                                'quantity_ordered' => $pl['qty'],
                                'quantity_received' => $bcStatus === 'received' ? $pl['qty'] : 0,
                                'unit_price' => $pl['unit_price'],
                                'total_price' => $pl['total'],
                            ], $this->timestamps($poDate->format('Y-m-d 10:30:00'))));
                            $insertedPoLines[] = ['id' => $plId] + $pl;
                            $crees++;
                        }
                    }

                    // Bon de réception & lot périssable + facture fournisseur
                    if ($bcStatus === 'received' && $hasReceipts && $insertedPoLines !== []) {
                        $brNum = 'BR-DEMO-'.$tag;
                        $brId = $this->insert('goods_receipts', array_merge([
                            'number' => $brNum,
                            'purchase_order_id' => $poId,
                            'supplier_id' => $supplierId,
                            'delivery_note_number' => 'BL-F-'.$tag,
                            'received_at' => $poDate->format('Y-m-d 16:00:00'),
                            'status' => 'received',
                            'total_amount' => $poTotal,
                            'notes' => '[demo] Réception conforme au magasin central',
                            'received_by' => $storekeeperId,
                        ], $this->timestamps($poDate->format('Y-m-d 16:00:00'))));
                        $crees++;

                        foreach ($insertedPoLines as $idxLine => $ipl) {
                            $grLineId = $this->insert('goods_receipt_lines', array_merge([
                                'goods_receipt_id' => $brId,
                                'purchase_order_line_id' => $ipl['id'],
                                'stock_item_id' => $ipl['item']['id'],
                                'quantity_ordered' => $ipl['qty'],
                                'quantity_delivered' => $ipl['qty'],
                                'quantity_accepted' => $ipl['qty'],
                                'quantity_rejected' => 0,
                                'unit_cost' => $ipl['unit_price'],
                                'total_cost' => $ipl['total'],
                            ], $this->timestamps($poDate->format('Y-m-d 16:00:00'))));
                            $crees++;

                            if ($this->tableExists('stock_movements')) {
                                $this->insert('stock_movements', array_merge([
                                    'stock_item_id' => $ipl['item']['id'],
                                    'type' => 'in',
                                    'quantity' => $ipl['qty'],
                                    'stock_after' => max($ipl['qty'], $ipl['item']['stock'] + $ipl['qty']),
                                    'unit_cost' => $ipl['unit_price'],
                                    'source_type' => 'goods_receipt',
                                    'source_id' => $brId,
                                    'reason' => "Réception {$brNum}",
                                    'user_id' => $storekeeperId,
                                    'occurred_at' => $poDate->format('Y-m-d 16:00:00'),
                                ], $this->timestamps($poDate->format('Y-m-d 16:00:00'))));
                                $crees++;
                            }

                            if ($hasLots && $idxLine === 0) {
                                $this->insert('stock_lots', array_merge([
                                    'stock_item_id' => $ipl['item']['id'],
                                    'goods_receipt_line_id' => $grLineId,
                                    'lot_number' => 'LOT-'.$tag,
                                    'expires_on' => $poDate->addDays(45)->toDateString(),
                                    'quantity_remaining' => $ipl['qty'],
                                ], $this->timestamps($poDate->format('Y-m-d 16:00:00'))));
                                $crees++;
                            }
                        }

                        if ($hasSupplierInvoices) {
                            $invNumber = 'FAC-F-'.$tag;
                            if ($this->findId('supplier_invoices', ['supplier_id' => $supplierId, 'number' => $invNumber]) === null) {
                                // TVA 19,25 % incluse dans $poTotal
                                $ht = (int) round(($poTotal * 10000) / 11925);
                                $vat = $poTotal - $ht;
                                $this->insert('supplier_invoices', array_merge([
                                    'supplier_id' => $supplierId,
                                    'purchase_order_id' => $poId,
                                    'number' => $invNumber,
                                    'invoice_date' => $poDate->toDateString(),
                                    'due_date' => $poDate->addDays(30)->toDateString(),
                                    'charge_account' => '602000',
                                    'label' => "Facture {$bcNum} — approvisionnement hôtelier",
                                    'amount_ttc' => $poTotal,
                                    'amount_ht' => $ht,
                                    'amount_vat' => $vat,
                                    'tax_rate_code' => 'TVA_1925',
                                    'withholding_basis_points' => 0,
                                    'withholding_amount' => 0,
                                    'net_payable' => $poTotal,
                                    'created_by' => $financeId,
                                ], $this->timestamps($poDate->format('Y-m-d 17:00:00'))));
                                $crees++;
                            }
                        }
                    }
                }
            }
        }

        return $crees;
    }

    private function seedStoreOperations(DemoContext $ctx, ?int $storekeeperId, ?int $financeId): int
    {
        if ($ctx->stockItems === []) {
            return 0;
        }

        $crees = 0;
        $rng = $ctx->rng;
        $months = $ctx->timeline->months();

        // Départements demandeurs filtrés sur les modules actifs
        $reqDepartments = ['reception', 'economat', 'direction'];
        if ($ctx->hasModule('restaurant') && (int) ($ctx->config['restaurants_count'] ?? 0) > 0) {
            $reqDepartments[] = 'restaurant';
        }
        if ($ctx->hasModule('housekeeping')) {
            $reqDepartments[] = 'housekeeping';
        }
        if ($ctx->hasModule('shop') && (int) ($ctx->config['shops_count'] ?? 0) > 0) {
            $reqDepartments[] = 'boutique';
        }

        $reqStatuses = ['delivered', 'delivered', 'approved', 'pending', 'awaiting_endorsement', 'rejected'];
        $seq = 1;

        foreach ($months as $mIdx => $m) {
            // 2 demandes au magasin par mois + statuts en attente sur le mois courant
            $numReqs = ($mIdx === count($months) - 1) ? 4 : 2;
            for ($r = 0; $r < $numReqs; $r++) {
                $num = 'DM-DEMO-'.str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                if (! $this->tableExists('stock_requisitions') || $this->findId('stock_requisitions', ['number' => $num]) !== null) {
                    continue;
                }

                $isLastMonth = ($mIdx === count($months) - 1);
                $status = $isLastMonth ? $reqStatuses[$r % count($reqStatuses)] : 'delivered';
                $dept = $reqDepartments[($seq + $r) % count($reqDepartments)];
                $date = $isLastMonth && $r >= 2 ? $ctx->timeline->today : $m['start']->addDays($rng->int(0, max(0, $m['days'] - 1)));
                $reqTs = $date->format('Y-m-d 10:00:00');
                $reviewedAt = in_array($status, ['approved', 'delivered', 'rejected'], true) ? $date->format('Y-m-d 11:30:00') : null;
                $deliveredAt = $status === 'delivered' ? $date->format('Y-m-d 14:00:00') : null;

                $reqId = $this->insert('stock_requisitions', array_merge([
                    'number' => $num,
                    'department' => $dept,
                    'status' => $status,
                    'purpose' => "Dotation service {$dept} — {$m['label']}",
                    'requested_by' => $financeId,
                    'reviewed_by' => $reviewedAt ? $storekeeperId : null,
                    'reviewed_at' => $reviewedAt,
                    'delivered_at' => $deliveredAt,
                ], $this->timestamps($reqTs)));
                $crees++;

                if ($this->tableExists('stock_requisition_lines')) {
                    for ($l = 0; $l < 2; $l++) {
                        $item = $ctx->stockItems[($seq * 3 + $l) % count($ctx->stockItems)];
                        $qty = $rng->int(2, 6);
                        $this->insert('stock_requisition_lines', array_merge([
                            'stock_requisition_id' => $reqId,
                            'stock_item_id' => $item['id'],
                            'quantity_requested' => $qty,
                            'quantity_issued' => $status === 'delivered' ? $qty : 0,
                        ], $this->timestamps($reqTs)));
                        $crees++;

                        if ($status === 'delivered' && $this->tableExists('stock_movements')) {
                            $this->insert('stock_movements', array_merge([
                                'stock_item_id' => $item['id'],
                                'type' => 'out',
                                'quantity' => -$qty,
                                'stock_after' => max(0, $item['stock'] - $qty),
                                'unit_cost' => $item['cost_cents'],
                                'source_type' => 'requisition',
                                'source_id' => $reqId,
                                'reason' => "Sortie magasin {$num} ({$dept})",
                                'user_id' => $storekeeperId,
                                'occurred_at' => $deliveredAt,
                            ], $this->timestamps($deliveredAt)));
                            $crees++;
                        }
                    }
                }
            }

            // Inventaire physique trimestriel / récent
            if (($mIdx % 3 === 0 || $mIdx === count($months) - 1) && $this->tableExists('stock_counts') && $this->tableExists('stock_count_lines')) {
                $invRef = 'INV-DEMO-'.$m['start']->format('Ym');
                if ($this->findId('stock_counts', ['reference' => $invRef]) === null) {
                    $invDate = $m['end']->toDateString();
                    $theoVal = 0;
                    $cntVal = 0;
                    $countLines = [];
                    $sampleSize = min(6, count($ctx->stockItems));
                    for ($i = 0; $i < $sampleSize; $i++) {
                        $item = $ctx->stockItems[($mIdx * 4 + $i) % count($ctx->stockItems)];
                        $theoQty = max(5, (int) round($item['stock']));
                        $delta = ($i === 0 && $ctx->edgeRate() >= 0.12) ? -1 : 0;
                        $cntQty = max(0, $theoQty + $delta);
                        $tv = $theoQty * $item['cost_cents'];
                        $cv = $cntQty * $item['cost_cents'];
                        $theoVal += $tv;
                        $cntVal += $cv;
                        $countLines[] = [
                            'item' => $item, 'theo_qty' => $theoQty, 'cnt_qty' => $cntQty,
                            'var_qty' => $delta, 'tv' => $tv, 'cv' => $cv, 'vv' => $cv - $tv,
                        ];
                    }

                    $countId = $this->insert('stock_counts', array_merge([
                        'reference' => $invRef,
                        'status' => 'closed',
                        'count_date' => $invDate,
                        'notes' => "[demo] Inventaire physique fin de période {$m['label']}",
                        'total_theoretical_value' => $theoVal,
                        'total_counted_value' => $cntVal,
                        'variance_value' => $cntVal - $theoVal,
                        'loss_value' => max(0, $theoVal - $cntVal),
                        'surplus_value' => max(0, $cntVal - $theoVal),
                        'opened_by' => $storekeeperId,
                        'closed_by' => $financeId,
                        'closed_at' => $invDate.' 18:00:00',
                    ], $this->timestamps($invDate.' 18:00:00')));
                    $crees++;

                    foreach ($countLines as $cl) {
                        $this->insert('stock_count_lines', array_merge([
                            'stock_count_id' => $countId,
                            'stock_item_id' => $cl['item']['id'],
                            'theoretical_quantity' => $cl['theo_qty'],
                            'counted_quantity' => $cl['cnt_qty'],
                            'variance_quantity' => $cl['var_qty'],
                            'unit_cost' => $cl['item']['cost_cents'],
                            'theoretical_value' => $cl['tv'],
                            'counted_value' => $cl['cv'],
                            'variance_value' => $cl['vv'],
                            'reason' => $cl['var_qty'] < 0 ? 'waste' : null,
                        ], $this->timestamps($invDate.' 18:00:00')));
                        $crees++;
                    }
                }
            }
        }

        // Bon de transfert vers un dépôt de service actif
        if ($ctx->serviceStoreIds !== [] && $this->tableExists('stock_transfers') && $this->tableExists('stock_transfer_lines')) {
            $firstStoreId = reset($ctx->serviceStoreIds);
            $btNum = 'BT-DEMO-0001';
            if ($this->findId('stock_transfers', ['number' => $btNum]) === null) {
                $item = $ctx->stockItems[0];
                $qty = 5;
                $val = $qty * $item['cost_cents'];
                $btDate = $ctx->timeline->today->subDays(2)->format('Y-m-d 09:30:00');
                $btId = $this->insert('stock_transfers', array_merge([
                    'number' => $btNum,
                    'service_store_id' => $firstStoreId,
                    'status' => 'validated',
                    'transferred_at' => $btDate,
                    'total_value' => $val,
                    'transferred_by' => $storekeeperId,
                    'notes' => '[demo] Transfert vers dépôt de service',
                ], $this->timestamps($btDate)));
                $crees++;

                $this->insert('stock_transfer_lines', array_merge([
                    'stock_transfer_id' => $btId,
                    'stock_item_id' => $item['id'],
                    'quantity' => $qty,
                    'unit_cost' => $item['cost_cents'],
                    'total_cost' => $val,
                ], $this->timestamps($btDate)));
                $crees++;
            }
        }

        // Sortie hors établissement (BSE-DEMO-0001)
        if ($this->tableExists('external_issues') && $this->tableExists('external_issue_lines')) {
            $bseNum = 'BSE-DEMO-0001';
            if ($this->findId('external_issues', ['number' => $bseNum]) === null) {
                $item = $ctx->stockItems[min(1, count($ctx->stockItems) - 1)];
                $qty = 2;
                $val = $qty * $item['cost_cents'];
                $bseDate = $ctx->timeline->today->subDays(3)->format('Y-m-d 15:00:00');
                $bseId = $this->insert('external_issues', array_merge([
                    'number' => $bseNum,
                    'reason' => 'donation',
                    'status' => 'validated',
                    'issued_at' => $bseDate,
                    'beneficiary_name' => 'Association Écoles Bafoussam',
                    'beneficiary_phone' => '+237 699001122',
                    'total_value' => $val,
                    'issued_by' => $storekeeperId,
                    'notes' => '[demo] Sortie exceptionnelle hors établissement',
                ], $this->timestamps($bseDate)));
                $crees++;

                $this->insert('external_issue_lines', array_merge([
                    'external_issue_id' => $bseId,
                    'stock_item_id' => $item['id'],
                    'quantity' => $qty,
                    'unit_cost' => $item['cost_cents'],
                    'total_cost' => $val,
                ], $this->timestamps($bseDate)));
                $crees++;
            }
        }

        return $crees;
    }

    private function tarifs(int $itemId, array $tarifs, array $parNom): void
    {
        if (! $this->tableExists('stock_item_supplier')) {
            return;
        }

        foreach ($tarifs as [$fournisseur, $prix]) {
            $this->insertOnce(
                'stock_item_supplier',
                ['stock_item_id' => $itemId, 'supplier_id' => $parNom[$fournisseur]],
                array_merge(['purchase_price' => (int) $prix * 100, 'priced_at' => $this->jours(-20)], $this->timestamps())
            );
        }
    }

    private function unite(string $demande): string
    {
        $unites = $this->unitesConnues();
        if ($unites === []) {
            return $demande;
        }
        $cle = mb_strtolower(trim($demande));
        if (isset($unites[$cle])) {
            return $unites[$cle];
        }
        $abbr = self::UNITE_MAP[$cle] ?? self::UNITE_MAP[$demande] ?? null;
        if ($abbr !== null && isset($unites[mb_strtolower($abbr)])) {
            return $unites[mb_strtolower($abbr)];
        }
        $nom = ucfirst(trim($demande));
        $abbr ??= mb_strtolower(mb_substr($nom, 0, 8));
        $hasShort = $this->columnExists('stock_units', 'short_name');
        $this->insertOnce('stock_units', ['name' => $nom], array_merge(
            array_filter([
                'short_name' => $hasShort ? $abbr : null,
                'sort_order' => 99,
                'is_active' => true,
            ], fn ($v) => $v !== null),
            $this->timestamps()
        ));
        $val = $hasShort ? $abbr : $nom;
        $this->unitesConnues[mb_strtolower($nom)] = $val;
        $this->unitesConnues[mb_strtolower($abbr)] = $val;
        $this->unitesConnues[$cle] = $val;

        return $val;
    }

    private function unitesConnues(): array
    {
        if ($this->unitesConnues !== null) {
            return $this->unitesConnues;
        }
        $this->unitesConnues = [];
        if ($this->tableExists('stock_units')) {
            $hasShort = $this->columnExists('stock_units', 'short_name');
            $sql = $hasShort ? 'SELECT name, short_name FROM stock_units' : 'SELECT name FROM stock_units';
            foreach ($this->pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $short = ! empty($row['short_name']) ? (string) $row['short_name'] : (string) $row['name'];
                $this->unitesConnues[mb_strtolower((string) $row['name'])] = $short;
                $this->unitesConnues[mb_strtolower($short)] = $short;
            }
        }

        return $this->unitesConnues;
    }
}
