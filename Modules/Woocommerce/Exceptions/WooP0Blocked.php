<?php
namespace Modules\Woocommerce\Exceptions;
final class WooP0Blocked extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $state='blocked') { parent::__construct($reason); }
}
