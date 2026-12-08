<?php

namespace Modules\ZatcaIntegrationKsa\Services;

use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ZatcaProcessingLock
{
    public function forWarehouse(string $database, int $warehouseId): Lock
    {
        $storeName = (string) config('zatcaintegrationksa.processing_lock_store', 'file');
        if ($storeName === '') {
            throw new RuntimeException('ZATCA requires a persistent processing lock store.');
        }
        $store = Cache::store($storeName)->getStore();
        if ($store instanceof ArrayStore || ! $store instanceof LockProvider) {
            throw new RuntimeException('ZATCA requires a persistent cache store with atomic locks; array/null caches are unsafe.');
        }

        return $store->lock(
            self::key($database, $warehouseId),
            (int) config('zatcaintegrationksa.processing_lock_seconds', 180)
        );
    }

    public static function key(string $database, int $warehouseId): string
    {
        return 'zatca:egs-processing:'.sha1($database.':'.$warehouseId);
    }
}
