<?php

namespace App\Exceptions;

use RuntimeException;

/** A derived product-search index is not yet certified ready for reads. */
class ProductSearchIndexUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Product search is temporarily unavailable while its index is being prepared.');
    }
}
