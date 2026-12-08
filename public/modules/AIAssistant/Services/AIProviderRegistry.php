<?php

namespace Modules\AIAssistant\Services;

use InvalidArgumentException;
use Modules\AIAssistant\Contracts\AIProvider;

class AIProviderRegistry
{
    /** @var array<string, AIProvider> */
    private array $providers = [];

    public function register(AIProvider $provider): void
    {
        $this->providers[$provider->key()] = $provider;
    }

    public function has(string $key): bool
    {
        return isset($this->providers[$key]);
    }

    public function get(string $key): AIProvider
    {
        if (!$this->has($key)) {
            throw new InvalidArgumentException("Unsupported AI provider: {$key}");
        }

        return $this->providers[$key];
    }

    /** @return string[] */
    public function keys(): array
    {
        return array_keys($this->providers);
    }
}
