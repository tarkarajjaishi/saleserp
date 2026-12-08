<?php

namespace App\Services\Demo\Vertical;

use InvalidArgumentException;

/**
 * Loads the versioned vertical data files under database/demo/{vertical}/.
 */
final class VerticalDemoDefinitions
{
    public const VERTICALS = ['allinone', 'pharmacy', 'restaurant', 'electronics', 'repair', 'supermarket', 'ecommerce'];

    public static function assertKnown(string $vertical): string
    {
        $vertical = strtolower(trim($vertical));
        if (!in_array($vertical, self::VERTICALS, true)) {
            throw new InvalidArgumentException(
                "Unknown vertical [{$vertical}]. Use one of: ".implode(', ', self::VERTICALS).'.'
            );
        }

        return $vertical;
    }

    /** The only database a vertical may be built into, unless overridden in .env. */
    public static function allowedDatabase(string $vertical): string
    {
        $vertical = self::assertKnown($vertical);

        return (string) env('DEMO_VERTICAL_DB_'.strtoupper($vertical), 'salepro_demo_'.$vertical);
    }

    public static function snapshotPath(string $vertical): string
    {
        return storage_path('app/demo-snapshots/'.self::assertKnown($vertical).'.sql');
    }

    /**
     * @param string $scale 'full' or 'small' (tests: fewer products and days)
     */
    public static function load(string $vertical, string $scale = 'full'): array
    {
        $vertical = self::assertKnown($vertical);
        $dir = database_path('demo/'.$vertical);
        $definition = require $dir.'/vertical.php';
        $definition['products'] = require $dir.'/products.php';
        $definition['people'] = require database_path('demo/shared/people.php');
        $definition['scale'] = $scale;

        foreach (['key', 'seed', 'business', 'warehouses', 'customers', 'suppliers', 'history', 'products'] as $key) {
            if (!array_key_exists($key, $definition)) {
                throw new InvalidArgumentException("Vertical [{$vertical}] definition is missing [{$key}].");
            }
        }

        $codes = array_column($definition['products'], 'code');
        if (count($codes) !== count(array_unique($codes))) {
            throw new InvalidArgumentException("Vertical [{$vertical}] has duplicate product codes.");
        }

        if ($scale === 'small') {
            $definition = self::shrink($definition);
        }

        return $definition;
    }

    /**
     * A fast variant for feature tests: a slice of the catalogue (keeping every
     * product a kept combo or recipe needs) and a short history.
     */
    private static function shrink(array $definition): array
    {
        $keep = [];
        $byCategory = [];
        foreach ($definition['products'] as $product) {
            $byCategory[$product['category']][] = $product;
        }
        foreach ($byCategory as $products) {
            foreach (array_slice($products, 0, 3) as $product) {
                $keep[$product['code']] = $product;
            }
        }
        foreach ($definition['products'] as $product) {
            if (!empty($product['flags']['low_stock']) || !empty($product['flags']['imei'])) {
                $keep[$product['code']] = $product;
                break;
            }
        }
        // Combo components must exist when the combo is kept.
        $all = array_column($definition['products'], null, 'code');
        foreach ($keep as $product) {
            foreach ($product['components'] ?? [] as [$code]) {
                if (isset($all[$code])) {
                    $keep[$code] = $all[$code];
                }
            }
        }
        $order = array_flip(array_column($definition['products'], 'code'));
        uksort($keep, fn ($a, $b) => $order[$a] <=> $order[$b]);
        $definition['products'] = array_values($keep);

        $definition['history']['days'] = min(10, (int) $definition['history']['days']);
        [$min, $max] = $definition['history']['sales_per_day'];
        $definition['history']['sales_per_day'] = [max(2, intdiv($min, 6)), max(3, intdiv($max, 6))];
        $definition['history']['restock_every_days'] = 5;
        $definition['history']['transfer_every_days'] = 4;

        return $definition;
    }
}
