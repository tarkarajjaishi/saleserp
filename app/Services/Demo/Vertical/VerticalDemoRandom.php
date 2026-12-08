<?php

namespace App\Services\Demo\Vertical;

/**
 * Small seeded generator (xorshift32) so a vertical rebuild produces the same
 * data. Independent of PHP's global mt_rand state, which application code may
 * also consume.
 */
final class VerticalDemoRandom
{
    private int $state;

    public function __construct(int $seed)
    {
        $this->state = ($seed & 0xFFFFFFFF) ?: 0x9E3779B9;
    }

    public function next(): int
    {
        $x = $this->state;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->state = $x & 0xFFFFFFFF;

        return $this->state;
    }

    /** Float in [0, 1). */
    public function float(): float
    {
        return $this->next() / 4294967296;
    }

    public function between(int $min, int $max): int
    {
        if ($max <= $min) {
            return $min;
        }

        return $min + ($this->next() % ($max - $min + 1));
    }

    public function chance(float $probability): bool
    {
        return $this->float() < $probability;
    }

    public function pick(array $items): mixed
    {
        $items = array_values($items);

        return $items[$this->next() % count($items)];
    }

    /**
     * Pick a key from [key => weight].
     */
    public function weightedKey(array $weights): string|int
    {
        $total = array_sum($weights);
        $roll = $this->float() * $total;
        foreach ($weights as $key => $weight) {
            $roll -= $weight;
            if ($roll < 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }

    /**
     * Pick one item using a weight read from each item.
     */
    public function weightedItem(array $items, callable $weight): mixed
    {
        $weights = [];
        foreach (array_values($items) as $i => $item) {
            $weights[$i] = max(0.0001, (float) $weight($item));
        }

        return array_values($items)[$this->weightedKey($weights)];
    }
}
