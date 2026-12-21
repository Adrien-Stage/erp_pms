<?php

namespace Demo\Support;

use Carbon\CarbonImmutable;

/**
 * Calendrier saisonnier multi-mois (du start_date jusqu'à aujourd'hui) et matrice
 * stricte anti-chevauchement des chambres et espaces.
 */
final class CalendarTimeline
{
    public readonly CarbonImmutable $start;

    public readonly CarbonImmutable $today;

    /** @var array<string, bool> clé "room:{roomId}:{Y-m-d}" */
    private array $occupiedRoomNights = [];

    /** @var array<string, bool> clé "space:{spaceId}:{Y-m-d}" */
    private array $occupiedSpaces = [];

    /** Coefficients saisonniers Afrique Centrale (saison sèche & fêtes de fin d'année plus denses). */
    private const MONTH_SEASONALITY = [
        1 => 1.05,
        2 => 1.02,
        3 => 0.98,
        4 => 1.00,
        5 => 0.92,
        6 => 0.88,
        7 => 1.12,
        8 => 1.15,
        9 => 0.95,
        10 => 0.98,
        11 => 1.18,
        12 => 1.28,
    ];

    public function __construct(string $startDate, ?string $endDate = null)
    {
        $this->today = $endDate
            ? CarbonImmutable::parse($endDate)->startOfDay()
            : CarbonImmutable::today();
        $parsedStart = CarbonImmutable::parse($startDate)->startOfDay();
        $this->start = $parsedStart->greaterThan($this->today) ? $this->today : $parsedStart;
    }

    public function totalDays(): int
    {
        return max(1, (int) $this->start->diffInDays($this->today) + 1);
    }

    /**
     * Retourne la liste ordonnée des mois couverts par la plage [start .. today].
     *
     * @return list<array{year:int, month:int, label:string, start:CarbonImmutable, end:CarbonImmutable, days:int, factor:float}>
     */
    public function months(): array
    {
        $list = [];
        $cursor = $this->start->startOfMonth();

        while ($cursor->lessThanOrEqualTo($this->today)) {
            $mStart = $cursor->greaterThan($this->start) ? $cursor : $this->start;
            $mEnd = $cursor->endOfMonth()->startOfDay();
            if ($mEnd->greaterThan($this->today)) {
                $mEnd = $this->today;
            }
            $monthNum = $cursor->month;
            $list[] = [
                'year' => $cursor->year,
                'month' => $monthNum,
                'label' => $cursor->format('Y-m'),
                'start' => $mStart,
                'end' => $mEnd,
                'days' => max(1, (int) $mStart->diffInDays($mEnd) + 1),
                'factor' => self::MONTH_SEASONALITY[$monthNum] ?? 1.0,
            ];
            $cursor = $cursor->addMonthNoOverflow()->startOfMonth();
        }

        return $list;
    }

    /** Coefficient journalier combinant saison et jour de la semaine (pic mer/jeu corporatif + ven/sam loisirs). */
    public function dayFactor(CarbonImmutable $day): float
    {
        $season = self::MONTH_SEASONALITY[$day->month] ?? 1.0;
        $dow = (int) $day->dayOfWeekIso; // 1=Lun .. 7=Dim
        $weekFactor = match ($dow) {
            5, 6 => 1.22,
            3, 4 => 1.08,
            7 => 0.90,
            default => 0.85,
        };

        return $season * $weekFactor;
    }

    /**
     * Vérifie et verrouille les nuitées [checkIn, checkIn + nights) pour éviter tout chevauchement.
     */
    public function tryReserveRoom(int $roomId, CarbonImmutable $checkIn, int $nights): bool
    {
        $nights = max(1, $nights);
        for ($i = 0; $i < $nights; $i++) {
            $key = $roomId.':'.$checkIn->addDays($i)->toDateString();
            if (isset($this->occupiedRoomNights[$key])) {
                return false;
            }
        }

        for ($i = 0; $i < $nights; $i++) {
            $key = $roomId.':'.$checkIn->addDays($i)->toDateString();
            $this->occupiedRoomNights[$key] = true;
        }

        return true;
    }

    /**
     * Pré-remplit les nuitées déjà occupées en base pour respecter l'existant réel.
     */
    public function markOccupied(int $roomId, string $checkIn, string $checkOut): void
    {
        $start = CarbonImmutable::parse($checkIn)->startOfDay();
        $end = CarbonImmutable::parse($checkOut)->startOfDay();
        $cursor = $start;
        $guard = 0;

        while ($cursor->lessThan($end) && $guard < 365) {
            $this->occupiedRoomNights[$roomId.':'.$cursor->toDateString()] = true;
            $cursor = $cursor->addDay();
            $guard++;
        }
    }

    public function occupiedNightsCount(): int
    {
        return count($this->occupiedRoomNights);
    }

    public function isRoomFreeOn(int $roomId, CarbonImmutable $day): bool
    {
        return ! isset($this->occupiedRoomNights[$roomId.':'.$day->toDateString()]);
    }

    /** Vérifie et réserve un espace (banquet / salle de fêtes) sur une date donnée. */
    public function tryReserveSpace(int $spaceId, CarbonImmutable $date): bool
    {
        $key = $spaceId.':'.$date->toDateString();
        if (isset($this->occupiedSpaces[$key])) {
            return false;
        }
        $this->occupiedSpaces[$key] = true;

        return true;
    }
}
