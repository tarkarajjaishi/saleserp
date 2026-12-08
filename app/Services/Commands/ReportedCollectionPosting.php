<?php

namespace App\Services\Commands;

/** Synchronous, exception-safe boundary for the reserved canonical tender. */
final class ReportedCollectionPosting
{
    public const METHOD = 'External collection';
    private static int $depth = 0;

    public static function active(): bool { return self::$depth > 0; }

    public static function run(callable $post): mixed
    {
        ++self::$depth;
        try { return $post(); } finally { --self::$depth; }
    }
}
