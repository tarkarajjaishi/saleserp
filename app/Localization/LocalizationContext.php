<?php

namespace App\Localization;

/** Replace this binding with a trusted tenant resolver when integrating SaaS. */
class LocalizationContext
{
    public function __construct(
        public readonly string $scope,
        public readonly string $product,
        public readonly ?string $connection = null,
    ) {
        if (!preg_match('/^[a-z0-9:_-]{1,100}$/D', $scope) || $product !== 'salepro') {
            throw new \InvalidArgumentException('Invalid localization context.');
        }
    }

    public function identity(): string
    {
        $name = $this->connection ?? config('database.default');
        $db = \Illuminate\Support\Facades\DB::connection($name);
        return hash('sha256', json_encode([$this->product, $this->scope, $name,
            $db->getConfig('driver'), $db->getConfig('host'), $db->getDatabaseName(),
            $db->getConfig('port'), $db->getTablePrefix(), $db->getConfig('unix_socket'), $db->getConfig('url')]));
    }
}
