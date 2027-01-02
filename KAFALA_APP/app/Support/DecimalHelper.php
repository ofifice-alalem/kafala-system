<?php

namespace App\Support;

/**
 * Single source of truth for exact string-based decimal normalization & formatting.
 *
 * Avoids duplicating scientific-notation handling across services and controllers.
 */
final class DecimalHelper
{
    public static function normalize(mixed $value, int $scale = 2): string
    {
        $raw = trim((string) ($value ?? '0'));
        if ($raw === '') {
            return bcadd('0', '0', $scale);
        }

        if (str_contains($raw, 'E') || str_contains($raw, 'e')) {
            $raw = number_format((float) $raw, $scale, '.', '');
        }

        return bcadd($raw, '0', $scale);
    }

    public static function formatTrimmed(mixed $value, int $scale = 2): string
    {
        $raw = self::normalize($value, $scale);

        if (str_contains($raw, '.')) {
            $raw = preg_replace('/(\.\d*?[1-9])0+$/', '$1', $raw) ?? $raw;
            $raw = preg_replace('/\.0+$/', '', $raw) ?? $raw;
        }

        return ($raw === '' || $raw === '-0') ? '0' : $raw;
    }
}
