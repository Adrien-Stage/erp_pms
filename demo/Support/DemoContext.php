<?php

namespace Demo\Support;

use App\Models\Tenant;

/**
 * Contexte partagé entre les seeders modulaires lors d'une exécution :
 * paramètres validés, graine RNG, calendrier saisonnier, modules actifs et
 * index des entités déjà insérées pour la cohérence inter-modules.
 */
final class DemoContext
{
    public readonly DemoRandom $rng;

    public readonly CalendarTimeline $timeline;

    /** @var array<string, int> */
    public array $departmentIdsByCode = [];

    /** @var array<string, list<int>> */
    public array $userIdsByRole = [];

    /** @var array<string, list<int>> */
    public array $userIdsByEmail = [];

    /** @var list<int> */
    public array $customerIds = [];

    /** @var list<int> */
    public array $partnerIds = [];

    /** @var array<string, int> */
    public array $roomTypeIdsByCode = [];

    /** @var list<array{id:int, number:string, room_type_id:int, type_code:string, price_cents:int, base_capacity:int, max_capacity:int}> */
    public array $rooms = [];

    /** @var list<int> */
    public array $serviceItemIds = [];

    /** @var list<int> */
    public array $roomPackageIds = [];

    /** @var list<int> */
    public array $supplierIds = [];

    /** @var list<array{id:int, name:string, reference:string, unit:string, cost_cents:int, stock:float, min:float, category_id:int}> */
    public array $stockItems = [];

    /** @var array<string, int> */
    public array $serviceStoreIds = [];

    /** @var list<array{id:int, booking_number:string, customer_id:int, room_id:int, check_in:string, check_out:string, status:string, total_amount:int, paid_amount:int, nights:int}> */
    public array $bookings = [];

    /** @var list<int> */
    public array $restaurantPosIds = [];

    /** @var list<int> */
    public array $shopPosIds = [];

    /** @var list<int> */
    public array $banquetSpaceIds = [];

    /** @var list<int> */
    public array $eventSpaceIds = [];

    /** @var array<string, int> */
    public array $cashSessionIds = [];

    /**
     * @param  array<string, mixed>  $config
     * @param  list<string>  $activeModules
     */
    public function __construct(
        public readonly array $config,
        public readonly array $activeModules,
        public readonly ?Tenant $tenant = null,
    ) {
        $this->rng = new DemoRandom((int) ($config['seed'] ?? 202601));
        $this->timeline = new CalendarTimeline(
            (string) ($config['start_date'] ?? now()->startOfYear()->toDateString()),
            $config['end_date'] ?? null,
        );
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->activeModules, true);
    }

    public function totalRoomsConfigured(): int
    {
        return (int) ($this->config['rooms_standard'] ?? 0)
            + (int) ($this->config['rooms_comfort'] ?? 0)
            + (int) ($this->config['rooms_junior_suite'] ?? 0)
            + (int) ($this->config['rooms_presidential_suite'] ?? 0);
    }

    public function priceFactor(): float
    {
        return DemoRandom::priceMultiplier((string) ($this->config['standing'] ?? 'standard'));
    }

    public function edgeRate(): float
    {
        return DemoRandom::edgeCaseRate((string) ($this->config['edge_cases'] ?? 'realistic'));
    }
}
