<?php

namespace Demo\Support;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Générateur pseudo-aléatoire reproductible piloté par la graine utilisateur.
 */
final class DemoRandom
{
    private Randomizer $rng;

    public function __construct(public readonly int $seed = 202601)
    {
        $this->rng = new Randomizer(new Mt19937($this->seed));
    }

    public function int(int $min, int $max): int
    {
        if ($min >= $max) {
            return $min;
        }

        return $this->rng->getInt($min, $max);
    }

    public function chance(float $probability): bool
    {
        if ($probability <= 0.0) {
            return false;
        }
        if ($probability >= 1.0) {
            return true;
        }

        return $this->rng->getInt(1, 10000) <= (int) round($probability * 10000);
    }

    /**
     * @template T
     *
     * @param  array<int, T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        $values = array_values($items);

        return $values[$this->rng->getInt(0, count($values) - 1)];
    }

    /**
     * Tire une clé selon des poids entiers positifs.
     *
     * @param  array<string|int, int>  $weights
     */
    public function pickWeighted(array $weights): string|int
    {
        $total = array_sum(array_map('intval', $weights));
        if ($total <= 0) {
            return array_key_first($weights);
        }

        $target = $this->rng->getInt(1, $total);
        $cumul = 0;
        foreach ($weights as $key => $weight) {
            $cumul += max(0, (int) $weight);
            if ($target <= $cumul) {
                return $key;
            }
        }

        return array_key_first($weights);
    }

    /**
     * Arrondit un montant FCFA au multiple de 500 FCFA le plus proche pour des tarifs réalistes.
     */
    public function roundFcfa(float $amount): int
    {
        return max(500, (int) (round($amount / 500) * 500));
    }

    public static function priceMultiplier(string $standing): float
    {
        return match ($standing) {
            'economic' => 0.78,
            'premium' => 1.38,
            default => 1.0,
        };
    }

    public static function edgeCaseRate(string $level): float
    {
        return match ($level) {
            'minimal' => 0.05,
            'intense' => 0.25,
            default => 0.12,
        };
    }
}
