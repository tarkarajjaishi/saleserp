<?php

namespace Modules\AIAssistant\Contracts;

use Modules\AIAssistant\DTO\ProviderChatRequest;
use Modules\AIAssistant\DTO\ProviderChatResponse;
use Modules\AIAssistant\DTO\ProviderIntentRequest;
use Modules\AIAssistant\DTO\ProviderIntentResponse;
use Modules\AIAssistant\Entities\AIProviderSetting;

interface AIProvider
{
    public function key(): string;

    public function chat(ProviderChatRequest $request, AIProviderSetting $setting): ProviderChatResponse;

    public function resolveIntent(ProviderIntentRequest $request, AIProviderSetting $setting): ProviderIntentResponse;
}
