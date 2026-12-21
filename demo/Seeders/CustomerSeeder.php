<?php

namespace Demo\Seeders;

use Demo\Config\DemoConfiguration;

/**
 * Clients, partenaires conventionnés et portefeuilles de caution.
 */
class CustomerSeeder extends AbstractModuleSeeder
{
    /** Marqueur porté par chaque client fictif, pour les reconnaître ensuite. */
    public const MARQUEUR = '[demo] Client de démonstration';

    public function module(): ?string
    {
        return null;
    }

    public function label(): string
    {
        return 'Clients, partenaires conventionnés et portefeuilles';
    }

    public function seed(): int
    {
        $ctx = $this->context();
        $rng = $ctx->rng;
        $p = $this->data['people'];

        $estimate = DemoConfiguration::estimateVolume($ctx->config, $ctx->activeModules);
        $targetCustomers = max(20, min(220, (int) ($estimate['customers'] ?? ($this->volume['customers'] ?? 30))));
        $crees = 0;

        for ($i = 0; $i < $targetCustomers; $i++) {
            $prenom = $this->cycle($p['first_names'], $i + $rng->int(0, 3));
            $nom = $this->cycle($p['last_names'], ($i * 3) + 1);
            $email = $this->emailDe($prenom, $nom, $i);
            $docType = $this->cycle($p['id_types'], $i);
            $docNum = 'DEMO-' . str_pad((string) (100000 + $i * 7), 6, '0', STR_PAD_LEFT);
            $createdAt = $ctx->timeline->start->addDays($rng->int(0, max(1, $ctx->timeline->totalDays() - 1)))->format('Y-m-d H:i:s');

            $existant = $this->findId('customers', ['email' => $email]);
            if ($existant !== null) {
                $ctx->customerIds[] = $existant;
                continue;
            }

            // Répartition Afrique centrale (~75 %) + international (~25 %)
            $country = $rng->chance(0.75)
                ? $rng->pick(['Cameroun', 'Gabon', 'Congo', 'Tchad', 'Guinée Équatoriale', 'Sénégal', "Côte d'Ivoire"])
                : $this->cycle($p['countries'], $i);

            $city = $country === 'Cameroun'
                ? $rng->pick(['Douala', 'Yaoundé', 'Bafoussam', 'Kribi', 'Garoua', 'Limbé', 'Dschang'])
                : $this->cycle($p['cities'], $i * 2);

            $id = $this->insert('customers', [
                'first_name' => $prenom,
                'last_name' => $nom,
                'email' => $email,
                'phone' => $this->telephone($i),
                'city' => $city,
                'country' => $country,
                'nationality' => $country,
                'id_document_type' => $docType,
                'id_document_number' => $docNum,
                'loyalty_level' => $rng->pickWeighted(['bronze' => 45, 'silver' => 30, 'gold' => 18, 'platinum' => 7]),
                'loyalty_points' => $rng->int(0, 4500),
                'is_vip' => $rng->chance(0.14),
                'notes' => self::MARQUEUR,
                'created_at' => $createdAt,
                'updated_at' => $this->now(),
            ]);

            $ctx->customerIds[] = $id;
            $crees++;
        }

        // Organisations partenaires + portefeuilles de dépôts
        if ($this->tableExists('partner_organizations')) {
            $actorId = $this->userIdByEmail('jean-paul.mbida@' . StaffSeeder::DOMAINE);
            foreach ($this->data['operations']['partner_organizations'] ?? [] as $idx => $org) {
                $partnerId = $this->findId('partner_organizations', ['name' => $org['name']]);
                if ($partnerId === null) {
                    $discountType = $org['discount_type'] ?? 'percentage';
                    $discountValue = (int) ($org['discount_value'] ?? 0);
                    if ($discountType === 'fixed') {
                        $discountValue *= 100;
                    }
                    $partnerId = $this->insert('partner_organizations', array_merge([
                        'name' => $org['name'],
                        'code' => $org['code'] ?? ('PART-' . ($idx + 1)),
                        'type' => $org['type'] ?? 'company',
                        'contact_name' => $org['contact_name'] ?? null,
                        'contact_email' => $org['contact_email'] ?? null,
                        'contact_phone' => $org['contact_phone'] ?? null,
                        'valid_from' => $ctx->timeline->start->toDateString(),
                        'valid_until' => $ctx->timeline->today->addYear()->toDateString(),
                        'discount_type' => $discountType,
                        'discount_value' => $discountValue,
                        'billing_terms' => $org['billing_terms'] ?? 'credit_30',
                        'has_convention' => true,
                        'is_active' => true,
                        'notes' => self::MARQUEUR,
                    ], $this->timestamps()));
                    $crees++;
                }
                $ctx->partnerIds[] = $partnerId;

                if ($idx < 3 && $this->tableExists('wallets') && $this->tableExists('wallet_entries')) {
                    $ownerType = 'App\\Models\\PartnerOrganization';
                    $walletId = $this->findId('wallets', ['owner_type' => $ownerType, 'owner_id' => $partnerId]);
                    if ($walletId === null) {
                        $depositCents = (1500000 + ($idx * 500000)) * 100;
                        $walletId = $this->insert('wallets', array_merge([
                            'owner_type' => $ownerType,
                            'owner_id' => $partnerId,
                            'currency' => 'XAF',
                            'balance' => $depositCents,
                        ], $this->timestamps($ctx->timeline->start->toDateTimeString())));
                        $crees++;

                        $reqKey = sprintf('00000000-0000-4000-8000-%012d', $walletId * 100 + $rng->int(1, 99));
                        $this->insert('wallet_entries', array_merge([
                            'wallet_id' => $walletId,
                            'request_key' => $reqKey,
                            'fingerprint' => hash('sha256', 'demo-wallet-' . $partnerId . '-' . $depositCents),
                            'kind' => 'deposit',
                            'amount' => $depositCents,
                            'balance_after' => $depositCents,
                            'metadata' => $this->json(['reference' => 'VIR-DEMO-' . ($idx + 1), 'note' => self::MARQUEUR]),
                            'created_by' => $actorId,
                        ], $this->timestamps($ctx->timeline->start->toDateTimeString())));
                        $crees++;
                    }
                }
            }
        }

        return $crees;
    }

    private function emailDe(string $prenom, string $nom, int $i): string
    {
        $normalise = fn (string $s) => strtolower(preg_replace(
            '/[^a-z]/i',
            '',
            iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s
        ));

        return $normalise($prenom) . '.' . $normalise($nom) . ($i + 1) . '@demo.invalid';
    }

    private function telephone(int $i): string
    {
        return '+237 6' . str_pad((string) (55000000 + $i * 111111), 8, '0', STR_PAD_LEFT);
    }
}
