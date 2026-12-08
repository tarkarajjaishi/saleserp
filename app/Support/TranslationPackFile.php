<?php

namespace App\Support;

use UnexpectedValueException;

final class TranslationPackFile
{
    public static function load(string $file): array
    {
        $pack = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($pack) || !is_array($pack['manifest'] ?? null) || !is_array($pack['entries'] ?? null)) {
            throw new UnexpectedValueException("Malformed translation pack: {$file}");
        }

        $seen = [];
        foreach ($pack['entries'] as $index => $entry) {
            if (!is_array($entry)
                || !is_string($entry['kind'] ?? null)
                || !is_string($entry['namespace'] ?? null)
                || !is_string($entry['group'] ?? null)
                || !is_string($entry['key'] ?? null)
                || trim($entry['key']) === ''
                || !is_string($entry['source'] ?? null)
                || trim($entry['source']) === ''
                || !array_key_exists('value', $entry)
                || !(is_string($entry['value']) || $entry['value'] === null)
                || (is_string($entry['value']) && trim($entry['value']) === '')) {
                throw new UnexpectedValueException("Malformed translation pack entry {$index}: {$file}");
            }

            $identity = implode("\0", [$entry['kind'], $entry['namespace'], $entry['group'], $entry['key']]);
            if (isset($seen[$identity])) {
                throw new UnexpectedValueException("Duplicate translation pack entry {$index}: {$file}");
            }
            $seen[$identity] = true;
        }

        return $pack;
    }

    /** @return array<int, array{key: string, value: ?string}> */
    public static function dbRows(string $file): array
    {
        return array_values(array_map(
            fn (array $entry): array => ['key' => $entry['key'], 'value' => $entry['value']],
            array_filter(
                self::load($file)['entries'],
                fn (array $entry): bool => $entry['kind'] === 'group'
                    && $entry['namespace'] === '*'
                    && $entry['group'] === 'db'
            )
        ));
    }
}
