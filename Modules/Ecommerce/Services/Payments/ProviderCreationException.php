<?php

namespace Modules\Ecommerce\Services\Payments;

use RuntimeException;

class ProviderCreationException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $outcomeUnknown, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
