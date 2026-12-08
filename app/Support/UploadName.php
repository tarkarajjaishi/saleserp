<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Base for uploaded file names. The old date("Ymdhis") used a 12-hour clock
 * without am/pm and no random part, so uploads at 01:05 and 13:05 (or two
 * in the same second) overwrote each other.
 */
final class UploadName
{
    public static function stamp(): string
    {
        return date('YmdHis') . '-' . Str::lower(Str::random(6));
    }
}
