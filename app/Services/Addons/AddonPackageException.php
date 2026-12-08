<?php

namespace App\Services\Addons;

use RuntimeException;

/**
 * A package was refused, or its installation failed and was rolled back.
 * The message is safe to show to the administrator.
 */
class AddonPackageException extends RuntimeException
{
}
