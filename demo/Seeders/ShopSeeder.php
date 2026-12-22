<?php

namespace Demo\Seeders;

use Demo\Registre;

/**
 * Boutique multi-mois : points de vente boutique, rayons, articles (avec seuils
 * d'alerte) et ventes mensuelles + J0 dont imputations chambre.
 */
class ShopSeeder extends AbstractModuleSeeder
{
    public function module(): ?string
    {
        return 'shop';
    }

    public function label(): string
    {
        return 'Boutique : points de vente, catalogue et ventes multi-mois';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $shopsTarget = (int) ($ctx->config['shops_count'] ?? 1);
        if ($shopsTarget <= 0 || ! $this->tableExists('shop_products')) {
            return 0;
        }

        $s = $this->data['shop'];
        $rng = $ctx->rng;
        $priceFactor = $ctx->priceFactor();
        $crees = 0;

        // 1. Points de vente boutique
        $shopPosIds = $this->ensureShopPos($ctx, $shopsTarget, $crees);
        $primaryShopPosId = $shopPosIds[0] ?? null;

        // 2. Rayons
        $rayons = [];
        foreach ($s['categories'] as $rang => $cat) {
            $avant = $this->findId('shop_categories', ['name' => $cat['name']]);
            $rayons[$cat['name']] = $this->insertOnce(
                'shop_categories',
                ['name' => $cat['name']],
                array_merge([
                    'description' => $cat['description'],
                    'sort_order' => $rang,
                    'is_active' => true,
                ], $this->timestamps())
            );
            if ($avant === null) {
                $crees++;
            }
        }

        // 3. Articles (prix en centimes FCFA, seuil de réassort pour les alertes)
        $articles = [];
        foreach ($s['products'] as $rang => $produit) {
            $rayon = $rayons[$produit['category']] ?? null;
            if ($rayon === null) {
                continue;
            }
            $sku = 'DEMO-' . str_pad((string) ($rang + 1), 4, '0', STR_PAD_LEFT);
            $prixCentimes = $rng->roundFcfa((float) $produit['price'] * $priceFactor) * 100;
            $seuil = (int) ($produit['reorder_level'] ?? 5);
            $avant = $this->findId('shop_products', ['sku' => $sku])
                ?? $this->findId('shop_products', ['name' => $produit['name']]);

            if ($avant === null) {
                $id = $this->insert('shop_products', array_merge([
                    'shop_category_id' => $rayon,
                    'name' => $produit['name'],
                    'price' => $prixCentimes,
                    'stock_quantity' => (int) $produit['stock'],
                    'reorder_level' => $seuil,
                    'sku' => $sku,
                    'is_active' => true,
                ], $this->timestamps()));
                $crees++;
            } else {
                $id = $avant;
                if (Registre::contient($this->pdo, 'shop_products', $id)) {
                    $this->pdo->prepare('UPDATE shop_products SET price = ?, reorder_level = ?, stock_quantity = ? WHERE id = ?')
                        ->execute([$prixCentimes, $seuil, (int) $produit['stock'], $id]);
                }
            }

            $articles[] = ['id' => $id, 'name' => $produit['name'], 'price' => $prixCentimes];
        }

        if (! $this->tableExists('shop_orders') || $articles === []) {
            return $crees;
        }

        // 4. Ventes J0 + ventes mensuelles réparties du start_date à hier
        $caissiers = array_values(array_filter([
            $this->userIdByEmail('ulrich.nana@' . StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('prisca.feudjio@' . StaffSeeder::DOMAINE, false),
            $this->userIdByEmail('sylvie.tchamba@' . StaffSeeder::DOMAINE, false),
        ]));
        $operateurDefaut = $caissiers[0] ?? $this->anyUserId();
        if ($operateurDefaut === null) {
            return $crees;
        }

        $clients = $ctx->customerIds !== [] ? $ctx->customerIds : $this->ids('customers', 'notes = ?', [CustomerSeeder::MARQUEUR]);
        $sejourSuite = $this->sejourEnCours();
        $seq = 1;

        // 3 ventes J0 (dont 1 room_charge si séjour en cours)
        foreach (['cash', 'mtn_momo', 'room_charge'] as $idx => $methode) {
            $numero = 'DEMO-V' . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
            if ($this->findId('shop_orders', ['order_number' => $numero]) !== null) {
                continue;
            }
            $quand = $ctx->timeline->today->format('Y-m-d ') . sprintf('%02d:%02d:00', 9 + $idx, 15 + $idx * 10);
            $effectiveMethod = ($methode === 'room_charge' && $sejourSuite === null) ? 'card' : $methode;
            $crees += $this->createShopOrder(
                numero: $numero,
                posId: $primaryShopPosId,
                articles: $articles,
                idx: $idx,
                methode: $effectiveMethod,
                quand: $quand,
                operateur: $caissiers !== [] ? $caissiers[$idx % count($caissiers)] : $operateurDefaut,
                clients: $clients,
                sejour: $effectiveMethod === 'room_charge' ? $sejourSuite : null,
                rng: $rng
            );
        }

        // Ventes mensuelles historiques
        $yesterday = $ctx->timeline->today->subDay();
        foreach ($ctx->timeline->months() as $mIdx => $m) {
            if ($m['start']->greaterThan($yesterday)) {
                continue;
            }
            $nbVentes = max(3, min(20, (int) round(($m['days'] / 7) * max(1, count($shopPosIds)) * $m['factor'])));
            for ($v = 0; $v < $nbVentes; $v++) {
                $numero = 'DEMO-V' . str_pad((string) $seq++, 4, '0', STR_PAD_LEFT);
                if ($this->findId('shop_orders', ['order_number' => $numero]) !== null) {
                    continue;
                }
                $maxDate = $m['end']->greaterThan($yesterday) ? $yesterday : $m['end'];
                $d = $m['start']->addDays($rng->int(0, max(0, (int) $m['start']->diffInDays($maxDate))));
                $quand = $d->format('Y-m-d ') . sprintf('%02d:%02d:00', $rng->int(9, 19), $rng->int(0, 55));
                $posId = $shopPosIds !== [] ? $shopPosIds[($mIdx + $v) % count($shopPosIds)] : $primaryShopPosId;

                $crees += $this->createShopOrder(
                    numero: $numero,
                    posId: $posId,
                    articles: $articles,
                    idx: $seq,
                    methode: $rng->pick(['cash', 'mtn_momo', 'orange_money', 'card']),
                    quand: $quand,
                    operateur: $caissiers !== [] ? $rng->pick($caissiers) : $operateurDefaut,
                    clients: $clients,
                    sejour: null,
                    rng: $rng
                );
            }
        }

        return $crees;
    }

    /** @return list<int> */
    private function ensureShopPos(\Demo\Support\DemoContext $ctx, int $shopsTarget, int &$crees): array
    {
        if (! $this->tableExists('points_of_sale')) {
            return [];
        }
        $existing = $this->pdo->query(
            "SELECT id FROM points_of_sale WHERE kind = 'boutique' AND is_active = true ORDER BY sort_order, id"
        )->fetchAll(\PDO::FETCH_COLUMN);
        $existing = array_map('intval', $existing);

        $shopNames = ['Boutique Artisanale & Souvenirs', 'Comptoir Luxe & Soins', 'Galerie Boutique II'];
        $ids = [];
        for ($i = 0; $i < $shopsTarget; $i++) {
            if (isset($existing[$i])) {
                $posId = $existing[$i];
            } else {
                $slug = 'demo-boutique-' . ($i + 1);
                $posId = $this->findId('points_of_sale', ['slug' => $slug]) ?? $this->insert('points_of_sale', array_merge([
                    'code' => 'BOU' . ($i + 1),
                    'name' => $shopNames[$i] ?? ('Boutique #' . ($i + 1)),
                    'slug' => $slug,
                    'kind' => 'boutique',
                    'services' => $this->json(['stock']),
                    'service_modes' => $this->json(['takeaway']),
                    'series_prefix' => 'V' . ($i + 1),
                    'is_active' => true,
                    'sort_order' => 40 + $i,
                ], $this->timestamps()));
                $crees++;
            }
            $ids[] = $posId;
            $ctx->shopPosIds[] = $posId;
        }

        return $ids;
    }

    private function createShopOrder(
        string $numero,
        ?int $posId,
        array $articles,
        int $idx,
        string $methode,
        string $quand,
        int $operateur,
        array $clients,
        ?array $sejour,
        \Demo\Support\DemoRandom $rng,
    ): int {
        $crees = 0;
        $lignes = [];
        $total = 0;
        $pieces = 0;
        for ($l = 0; $l < $rng->int(1, 3); $l++) {
            $article = $articles[($idx * 2 + $l) % count($articles)];
            $qte = 1 + ($l % 2);
            $lignes[] = ['article' => $article, 'qte' => $qte];
            $total += $article['price'] * $qte;
            $pieces += $qte;
        }

        $estMiseEnChambre = ($methode === 'room_charge' && $sejour !== null);
        $bookingId = $estMiseEnChambre ? (int) $sejour['id'] : null;
        $customerId = $estMiseEnChambre
            ? (int) $sejour['customer_id']
            : ($clients === [] ? null : $clients[$idx % count($clients)]);

        $commandeId = $this->insert('shop_orders', array_merge([
            'order_number' => $numero,
            'point_of_sale_id' => $posId,
            'booking_id' => $bookingId,
            'customer_id' => $customerId,
            'customer_name' => $estMiseEnChambre ? $sejour['customer_name'] : null,
            'total_items' => $pieces,
            'subtotal' => $total,
            'tax_amount' => 0,
            'total_amount' => $total,
            'payment_status' => 'paid',
            'payment_method' => $methode,
            'paid_at' => $quand,
            'created_by' => $operateur,
            'notes' => '[demo] Vente de démonstration',
        ], $this->timestamps($quand)));
        $crees++;

        if ($estMiseEnChambre && $this->tableExists('folio_items')) {
            $folioId = $this->insert('folio_items', array_merge([
                'booking_id' => $bookingId,
                'customer_id' => $customerId,
                'type' => 'shop',
                'description' => "Boutique — Vente {$numero}",
                'quantity' => 1,
                'unit_price' => $total,
                'total_price' => $total,
                'is_complimentary' => false,
                'earns_points' => true,
                'recorded_by' => $operateur,
                'occurred_at' => $quand,
            ], $this->timestamps($quand)));
            $crees++;

            $this->pdo->prepare('UPDATE shop_orders SET folio_item_id = ? WHERE id = ?')->execute([$folioId, $commandeId]);
            $this->pdo->prepare(
                'UPDATE bookings SET extras_amount = extras_amount + ?, total_amount = total_amount + ?, balance_due = balance_due + ? WHERE id = ?'
            )->execute([$total, $total, $total, $bookingId]);
        }

        foreach ($lignes as $ligne) {
            $this->insert('shop_order_items', array_merge([
                'shop_order_id' => $commandeId,
                'shop_product_id' => $ligne['article']['id'],
                'quantity' => $ligne['qte'],
                'unit_price' => $ligne['article']['price'],
                'item_total' => $ligne['article']['price'] * $ligne['qte'],
            ], $this->timestamps($quand)));
            $crees++;
        }

        return $crees;
    }

    /** @return array{id:int, customer_id:int, customer_name:string}|null */
    private function sejourEnCours(): ?array
    {
        if (! $this->tableExists('bookings')) {
            return null;
        }
        $row = $this->pdo->query(
            "SELECT b.id, b.customer_id, c.first_name, c.last_name
             FROM bookings b JOIN customers c ON c.id = b.customer_id
             WHERE b.status = 'checked_in' AND b.booking_number LIKE 'DEMO-%'
             ORDER BY b.id LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        if (! $row) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'customer_id' => (int) $row['customer_id'],
            'customer_name' => trim($row['first_name'] . ' ' . $row['last_name']),
        ];
    }
}
