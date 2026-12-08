<?php

namespace App\Localization;

use Illuminate\Validation\ValidationException;

class TranslationValueValidator
{
    public static function tokens(string $text): array
    {
        preg_match_all('/(?<![\w]):[A-Za-z_][A-Za-z0-9_]*|\{\{?\s*(?:[A-Za-z_][A-Za-z0-9_]*|[0-9]+)\s*\}\}?|_(?:START|END|TOTAL|MAX|MENU|PAGE|PAGES|ENTRIES)_|\[(?:customer|supplier|reference|amount|product|name|date|company)\]|%(?:[0-9]+\$)?[sdif]/', $text, $matches);
        $tokens = array_unique($matches[0]); sort($tokens); return $tokens;
    }

    public static function validate(string $source, string $value): void
    {
        if (self::tokens($source) !== self::tokens($value)) {
            throw ValidationException::withMessages(['value' => 'Keep the original placeholders and formatter tokens (including letter case).']);
        }
        if (str_contains($source, '|') && substr_count($source, '|') !== substr_count($value, '|')) {
            throw ValidationException::withMessages(['value' => 'Keep the original plural alternatives.']);
        }
        preg_match_all('/(?:^|\|)\s*(\{[^}]+\}|[\[\]][^\[\]]+?[\[\]])/', $source, $expected);
        preg_match_all('/(?:^|\|)\s*(\{[^}]+\}|[\[\]][^\[\]]+?[\[\]])/', $value, $actual);
        if ($expected[1] !== $actual[1]) {
            throw ValidationException::withMessages(['value' => 'Keep the original plural count ranges.']);
        }
        if (preg_match('/<\s*(?:[a-z!\/])[^>]*>/i', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
            throw ValidationException::withMessages(['value' => 'Translation values must be plain text.']);
        }
    }
}
