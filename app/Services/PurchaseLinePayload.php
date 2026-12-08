<?php

namespace App\Services;

use InvalidArgumentException;
use JsonException;

/** Decode purchase rows without depending on PHP's per-form-variable limit. */
class PurchaseLinePayload
{
    public const REQUIRED = [
        'product_id', 'product_code', 'qty', 'recieved', 'purchase_unit', 'unit_cost',
        'net_unit_cost', 'net_unit_margin', 'net_unit_margin_type', 'net_unit_price',
        'discount', 'tax_rate', 'tax', 'subtotal',
    ];

    public const OPTIONAL = ['batch_no', 'expired_date', 'imei_number', 'raw_unit_cost', 'unit_discount', 'product_purchase_id'];

    public function decode(array $data): array
    {
        if (array_key_exists('purchase_lines', $data)) {
            if (!is_string($data['purchase_lines']) || $data['purchase_lines'] === '') {
                throw new InvalidArgumentException('The purchase product data is missing. Reload the purchase and try again.');
            }
            try {
                $rows = json_decode($data['purchase_lines'], true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new InvalidArgumentException('The purchase product data is incomplete or invalid. No purchase was saved.', 0, $e);
            }
            if (!is_array($rows) || !array_is_list($rows) || !$rows) {
                throw new InvalidArgumentException('A purchase must contain at least one complete product row.');
            }
            $count = $this->expectedCount($data['purchase_line_count'] ?? null);
            if ($count !== count($rows)) {
                throw new InvalidArgumentException('The number of received product rows differs from the purchase. No purchase was saved.');
            }
            foreach (array_merge(self::REQUIRED, self::OPTIONAL) as $key) {
                $data[$key] = [];
            }
            foreach ($rows as $index => $row) {
                if (!is_array($row)) {
                    throw new InvalidArgumentException('Purchase row '.($index + 1).' is invalid.');
                }
                foreach (array_merge(self::REQUIRED, ['raw_unit_cost', 'unit_discount']) as $key) {
                    if (!array_key_exists($key, $row) || $row[$key] === null || $row[$key] === '' || is_array($row[$key]) || is_object($row[$key])) {
                        throw new InvalidArgumentException('Purchase row '.($index + 1).' is incomplete ('.$key.').');
                    }
                }
                foreach (array_merge(self::REQUIRED, self::OPTIONAL) as $key) {
                    $value = $row[$key] ?? null;
                    if (is_array($value) || is_object($value) || is_bool($value)) {
                        throw new InvalidArgumentException('Purchase row '.($index + 1).' has an invalid '.$key.'.');
                    }
                    $data[$key][] = in_array($key, ['batch_no', 'expired_date', 'imei_number', 'product_purchase_id'], true) && $value === '' ? null : $value;
                }
            }
            $data['item'] = $count;
            return $data;
        }

        // Older forms remain supported, but a truncated POST must never become a
        // smaller, apparently successful invoice. The old hidden item count is
        // mandatory and every parallel array must have exactly that many rows.
        $count = $this->expectedCount($data['purchase_line_count'] ?? $data['item'] ?? null);
        foreach (self::REQUIRED as $key) {
            if (!isset($data[$key]) || !is_array($data[$key]) || !array_is_list($data[$key]) || count($data[$key]) !== $count) {
                throw new InvalidArgumentException('The purchase data is incomplete ('.$key.'). Reload the purchase; no purchase was saved.');
            }
        }
        foreach (self::OPTIONAL as $key) {
            if (!array_key_exists($key, $data)) {
                $data[$key] = array_fill(0, $count, null);
            } elseif (!is_array($data[$key]) || !array_is_list($data[$key]) || count($data[$key]) !== $count) {
                throw new InvalidArgumentException('The purchase data is incomplete ('.$key.'). No purchase was saved.');
            }
            if (in_array($key, ['batch_no', 'expired_date', 'imei_number', 'product_purchase_id'], true)) {
                $data[$key] = array_map(static fn ($value) => $value === '' ? null : $value, $data[$key]);
            }
        }
        return $data;
    }

    private function expectedCount($value): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || (int) $value > 10000) {
            throw new InvalidArgumentException('The purchase row count is missing or invalid. Reload the purchase and try again.');
        }
        return (int) $value;
    }
}
