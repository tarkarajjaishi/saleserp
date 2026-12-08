<?php

namespace Modules\AIAssistant\DTO;

final class InsightSeverity
{
    public const INFO = 'info';
    public const ATTENTION = 'attention';
    public const WARNING = 'warning';
    public const CRITICAL = 'critical';

    /**
     * @return array<string>
     */
    public static function all(): array
    {
        return [
            self::INFO,
            self::ATTENTION,
            self::WARNING,
            self::CRITICAL,
        ];
    }

    public static function isValid(string $severity): bool
    {
        return in_array($severity, self::all(), true);
    }
}
