<?php

namespace Demo\Config;

use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Paramétrage de capacité, profils prédéfinis, validation et estimation de
 * volume pour la génération du jeu de démonstration.
 */
final class DemoConfiguration
{
    public const PROFILE_SMALL = 'small';

    public const PROFILE_MEDIUM = 'medium';

    public const PROFILE_LARGE = 'large';

    public const PROFILE_CUSTOM = 'custom';

    public const STANDINGS = [
        'economic' => 'Économique',
        'standard' => 'Standard',
        'premium' => 'Haut de gamme',
    ];

    public const EDGE_CASES = [
        'minimal' => 'Minimal (≈ 5 %)',
        'realistic' => 'Réaliste (≈ 12 %)',
        'intense' => 'Intense (≈ 25 %)',
    ];

    /**
     * Profils prédéfinis prêts à l'emploi.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function profiles(): array
    {
        return [
            self::PROFILE_SMALL => [
                'label' => 'Petit hôtel (12 ch.)',
                'description' => 'Structure familiale ou auberge de charme, 1 point de restauration.',
                'rooms_standard' => 6,
                'rooms_comfort' => 4,
                'rooms_junior_suite' => 2,
                'rooms_presidential_suite' => 0,
                'restaurants_count' => 1,
                'banquet_halls_count' => 1,
                'bars_count' => 1,
                'kitchens_count' => 1,
                'event_halls_count' => 0,
                'shops_count' => 1,
                'target_occupancy' => 45,
                'standing' => 'economic',
                'edge_cases' => 'minimal',
            ],
            self::PROFILE_MEDIUM => [
                'label' => 'Hôtel moyen (25 ch.)',
                'description' => 'Établissement urbain complet avec restaurant, bar, banquet et salle des fêtes.',
                'rooms_standard' => 12,
                'rooms_comfort' => 8,
                'rooms_junior_suite' => 4,
                'rooms_presidential_suite' => 1,
                'restaurants_count' => 1,
                'banquet_halls_count' => 1,
                'bars_count' => 1,
                'kitchens_count' => 1,
                'event_halls_count' => 1,
                'shops_count' => 1,
                'target_occupancy' => 65,
                'standing' => 'standard',
                'edge_cases' => 'realistic',
            ],
            self::PROFILE_LARGE => [
                'label' => 'Grand hôtel (60 ch.)',
                'description' => 'Complexe hôtelier haut de gamme multi-restaurants et forte activité MICE.',
                'rooms_standard' => 28,
                'rooms_comfort' => 18,
                'rooms_junior_suite' => 10,
                'rooms_presidential_suite' => 4,
                'restaurants_count' => 2,
                'banquet_halls_count' => 2,
                'bars_count' => 2,
                'kitchens_count' => 2,
                'event_halls_count' => 2,
                'shops_count' => 1,
                'target_occupancy' => 80,
                'standing' => 'premium',
                'edge_cases' => 'realistic',
            ],
        ];
    }

    /**
     * Configuration initiale d'un établissement (paramètres sauvegardés sinon profil moyen).
     *
     * @return array<string, mixed>
     */
    public static function forTenant(Tenant $tenant): array
    {
        $saved = is_array($tenant->settings['demo_config'] ?? null)
            ? $tenant->settings['demo_config']
            : [];

        $modules = self::activeModules($tenant);
        $base = self::defaults($modules);

        $merged = array_merge($base, $saved);

        // Garantit des valeurs cohérentes avec l'année en cours si aucune date valide n'est sauvée.
        if (empty($merged['start_date']) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $merged['start_date'])) {
            $merged['start_date'] = $base['start_date'];
        }

        return $merged;
    }

    /**
     * @param  list<string>  $activeModules
     * @return array<string, mixed>
     */
    public static function defaults(array $activeModules = ['hotel', 'restaurant', 'shop']): array
    {
        $medium = self::profiles()[self::PROFILE_MEDIUM];
        $hasResto = in_array('restaurant', $activeModules, true);
        $hasShop = in_array('shop', $activeModules, true);

        return [
            'profile' => self::PROFILE_MEDIUM,
            'rooms_standard' => $medium['rooms_standard'],
            'rooms_comfort' => $medium['rooms_comfort'],
            'rooms_junior_suite' => $medium['rooms_junior_suite'],
            'rooms_presidential_suite' => $medium['rooms_presidential_suite'],
            'restaurants_count' => $hasResto ? $medium['restaurants_count'] : 0,
            'banquet_halls_count' => $hasResto ? $medium['banquet_halls_count'] : 0,
            'bars_count' => $hasResto ? $medium['bars_count'] : 0,
            'kitchens_count' => $hasResto ? $medium['kitchens_count'] : 0,
            'event_halls_count' => $medium['event_halls_count'],
            'shops_count' => $hasShop ? $medium['shops_count'] : 0,
            'seed' => 202601,
            'start_date' => now()->startOfYear()->toDateString(),
            'target_occupancy' => $medium['target_occupancy'],
            'standing' => $medium['standing'],
            'edge_cases' => $medium['edge_cases'],
        ];
    }

    /**
     * Valide un tableau de paramètres (depuis la modale ou un test) et retourne la configuration normalisée.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $activeModules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function validate(array $input, array $activeModules = ['hotel', 'restaurant', 'shop']): array
    {
        $defaults = self::defaults($activeModules);
        $payload = array_merge($defaults, array_filter($input, static fn ($v) => $v !== null && $v !== ''));
        $minYearDate = now()->subYear()->startOfYear()->toDateString();
        $today = now()->toDateString();

        $validator = Validator::make($payload, [
            'profile' => ['required', 'in:small,medium,large,custom'],
            'rooms_standard' => ['required', 'integer', 'min:0', 'max:200'],
            'rooms_comfort' => ['required', 'integer', 'min:0', 'max:150'],
            'rooms_junior_suite' => ['required', 'integer', 'min:0', 'max:80'],
            'rooms_presidential_suite' => ['required', 'integer', 'min:0', 'max:30'],
            'restaurants_count' => ['required', 'integer', 'min:0', 'max:10'],
            'banquet_halls_count' => ['required', 'integer', 'min:0', 'max:15'],
            'bars_count' => ['required', 'integer', 'min:0', 'max:15'],
            'kitchens_count' => ['required', 'integer', 'min:0', 'max:10'],
            'event_halls_count' => ['required', 'integer', 'min:0', 'max:10'],
            'shops_count' => ['required', 'integer', 'min:0', 'max:5'],
            'seed' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'start_date' => ['required', 'date', "after_or_equal:{$minYearDate}", "before_or_equal:{$today}"],
            'target_occupancy' => ['required', 'integer', 'min:10', 'max:95'],
            'standing' => ['required', 'in:economic,standard,premium'],
            'edge_cases' => ['required', 'in:minimal,realistic,intense'],
        ], [
            'rooms_standard.min' => 'Le nombre de chambres Standard doit être >= 0.',
            'start_date.after_or_equal' => "La date de début doit être postérieure au {$minYearDate}.",
            'start_date.before_or_equal' => 'La date de début ne peut pas être dans le futur.',
        ]);

        $validator->after(function ($v) use ($payload, $activeModules) {
            $totalRooms = (int) $payload['rooms_standard']
                + (int) $payload['rooms_comfort']
                + (int) $payload['rooms_junior_suite']
                + (int) $payload['rooms_presidential_suite'];

            if ($totalRooms < 1) {
                $v->errors()->add('rooms_standard', 'L’établissement doit comporter au moins 1 chambre au total.');
            }
            if ($totalRooms > 400) {
                $v->errors()->add('rooms_standard', 'La capacité totale ne peut pas dépasser 400 chambres.');
            }

            $restos = (int) $payload['restaurants_count'];
            $banquets = (int) $payload['banquet_halls_count'];
            $bars = (int) $payload['bars_count'];
            $kitchens = (int) $payload['kitchens_count'];

            if ($restos === 0 && ($banquets > 0 || $bars > 0 || $kitchens > 0)) {
                $v->errors()->add(
                    'restaurants_count',
                    'Au moins 1 restaurant est requis pour y rattacher les bars, cuisines et salles de banquet.'
                );
            }

            if (! in_array('restaurant', $activeModules, true) && $restos > 0) {
                $v->errors()->add(
                    'restaurants_count',
                    'Le module Restaurant est désactivé sur cet établissement : mettez les compteurs restaurant à 0 ou activez le module.'
                );
            }
        });

        $clean = $validator->validate();

        foreach ([
            'rooms_standard', 'rooms_comfort', 'rooms_junior_suite', 'rooms_presidential_suite',
            'restaurants_count', 'banquet_halls_count', 'bars_count', 'kitchens_count',
            'event_halls_count', 'shops_count', 'seed', 'target_occupancy',
        ] as $intKey) {
            $clean[$intKey] = (int) $clean[$intKey];
        }

        return $clean;
    }

    /**
     * Sauvegarde les paramètres sur l'établissement pour régénération ultérieure.
     *
     * @param  array<string, mixed>  $config
     */
    public static function saveToTenant(Tenant $tenant, array $config): void
    {
        $settings = is_array($tenant->settings) ? $tenant->settings : [];
        $settings['demo_config'] = $config;
        $tenant->update(['settings' => $settings]);
    }

    /**
     * Calcule le volume estimé avant lancement, selon la capacité, la période et les modules actifs.
     *
     * @param  array<string, mixed>  $config
     * @param  list<string>  $activeModules
     * @return array<string, mixed>
     */
    public static function estimateVolume(array $config, array $activeModules): array
    {
        $totalRooms = (int) ($config['rooms_standard'] ?? 0)
            + (int) ($config['rooms_comfort'] ?? 0)
            + (int) ($config['rooms_junior_suite'] ?? 0)
            + (int) ($config['rooms_presidential_suite'] ?? 0);

        $start = CarbonImmutable::parse((string) ($config['start_date'] ?? now()->startOfYear()->toDateString()));
        $today = CarbonImmutable::today();
        $days = max(1, (int) $start->diffInDays($today) + 1);
        $months = max(1, (int) ceil($days / 30));
        $occ = max(10, min(95, (int) ($config['target_occupancy'] ?? 65))) / 100.0;

        // Nuitées disponibles et vendues (moyenne 2,3 nuits / séjour)
        $availableRoomNights = $totalRooms * $days;
        $occupiedRoomNights = (int) round($availableRoomNights * $occ);
        $bookings = max(8, (int) round($occupiedRoomNights / 2.3));
        $customers = max(15, (int) round($bookings * 0.55)); // récurrence ~1,8 séjour/client

        $hasResto = in_array('restaurant', $activeModules, true) && (int) ($config['restaurants_count'] ?? 0) > 0;
        $hasShop = in_array('shop', $activeModules, true) && (int) ($config['shops_count'] ?? 0) > 0;
        $hasHousekeeping = in_array('housekeeping', $activeModules, true);
        $hasTechnique = in_array('technique', $activeModules, true);
        $hasRh = in_array('rh', $activeModules, true);
        $hasLedger = in_array('ledger', $activeModules, true);

        $restos = $hasResto ? (int) $config['restaurants_count'] : 0;
        $banquets = $hasResto ? (int) ($config['banquet_halls_count'] ?? 0) : 0;
        $eventHalls = (int) ($config['event_halls_count'] ?? 0);

        $restaurantOrders = $hasResto ? (int) round($days * max(2, $restos * 3 + $totalRooms * 0.18 * $occ)) : 0;
        $banquetEvents = ($hasResto && ($banquets + $eventHalls) > 0) ? max(2, $months * ($banquets + $eventHalls) * 2) : 0;
        $shopOrders = $hasShop ? (int) round($days * max(1.2, $totalRooms * 0.08 * (int) ($config['shops_count'] ?? 1))) : 0;
        $housekeepingTasks = $hasHousekeeping ? (int) round($occupiedRoomNights * 0.85) : 0;
        $maintenanceRequests = $hasTechnique ? max(4, (int) round($months * max(2, $totalRooms * 0.18))) : 0;
        $stockOperations = max(12, $months * (4 + $restos * 2)); // DA, BC, BR, DM, mouvements, inventaires
        $staffCount = min(90, max(20, 18 + (int) round($totalRooms * 0.65) + $restos * 6 + (int) ($config['shops_count'] ?? 0) * 2));
        $hrRecords = $hasRh ? $staffCount * 4 : 0; // employé + période + contrat + historique
        $cashSessions = (int) round($days * (1 + $restos + ($hasShop ? (int) ($config['shops_count'] ?? 1) : 0)));
        $ledgerEntries = $hasLedger ? (int) round($bookings + $restaurantOrders * 0.4 + $shopOrders * 0.4 + $stockOperations + $days) : 0;

        $totalRecords = $totalRooms + $customers + $staffCount + $hrRecords
            + ($bookings * 3) // booking + folio + paiement/facture
            + ($restaurantOrders * 3)
            + ($banquetEvents * 2)
            + ($shopOrders * 2)
            + $housekeepingTasks
            + ($maintenanceRequests * 3)
            + ($stockOperations * 6)
            + $cashSessions
            + $ledgerEntries;

        return [
            'days' => $days,
            'months' => $months,
            'total_rooms' => $totalRooms,
            'available_room_nights' => $availableRoomNights,
            'estimated_occupied_nights' => $occupiedRoomNights,
            'bookings' => $bookings,
            'customers' => $customers,
            'staff' => $staffCount,
            'hr_records' => $hrRecords,
            'restaurant_orders' => $restaurantOrders,
            'banquets' => $banquetEvents,
            'shop_orders' => $shopOrders,
            'housekeeping_tasks' => $housekeepingTasks,
            'maintenance_requests' => $maintenanceRequests,
            'stock_operations' => $stockOperations,
            'cash_sessions' => $cashSessions,
            'ledger_entries' => $ledgerEntries,
            'total_records' => $totalRecords,
            'async_recommended' => $totalRecords > 1200,
        ];
    }

    /**
     * @return list<string>
     */
    public static function activeModules(Tenant $tenant): array
    {
        return array_values(array_unique(array_merge(['hotel'], $tenant->modules ?? [])));
    }
}
