<?php

namespace App\Support;

/**
 * Decimal-safe crypto amount helpers. Invoice uniqueness uses string/integer math, not float.
 */
final class CryptoAmount
{
    public static function invoiceDecimals(string $asset): int
    {
        return strtolower(trim($asset)) === 'btc' ? 8 : 2;
    }

    public static function matcherDecimals(string $asset): int
    {
        return strtolower(trim($asset)) === 'btc' ? 8 : 6;
    }

    public static function normalize(string $amount, int $decimals): ?string
    {
        $amount = trim($amount);
        if ($amount === '' || ! preg_match('/^(?:0|[1-9]\d*)(?:\.\d+)?$/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        if (strlen($fraction) > $decimals && rtrim(substr($fraction, $decimals), '0') !== '') {
            return null;
        }

        $fraction = substr(str_pad($fraction, $decimals, '0', STR_PAD_RIGHT), 0, $decimals);

        return $whole.'.'.$fraction;
    }

    public static function addSteps(string $normalized, int $decimals, int $steps = 1): string
    {
        $minor = self::toMinor($normalized, $decimals);
        $minor = self::addMinor($minor, (string) $steps);

        return self::fromMinor($minor, $decimals);
    }

    public static function compare(string $left, string $right, int $decimals): int
    {
        $a = self::normalize($left, $decimals);
        $b = self::normalize($right, $decimals);

        if ($a === null || $b === null) {
            return strcmp($left, $right);
        }

        return self::compareMinor(self::toMinor($a, $decimals), self::toMinor($b, $decimals));
    }

    public static function toMinor(string $amount, int $decimals): string
    {
        $normalized = self::normalize($amount, $decimals) ?? $amount;
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
        $fraction = substr(str_pad($fraction, $decimals, '0', STR_PAD_RIGHT), 0, $decimals);
        $minor = ltrim($whole.$fraction, '0');

        return $minor === '' ? '0' : $minor;
    }

    public static function fromMinor(string $minor, int $decimals): string
    {
        $minor = ltrim($minor, '0');
        $minor = $minor === '' ? '0' : $minor;
        $minor = str_pad($minor, $decimals + 1, '0', STR_PAD_LEFT);
        $whole = substr($minor, 0, -$decimals) ?: '0';
        $fraction = $decimals > 0 ? substr($minor, -$decimals) : '';

        return $decimals > 0 ? $whole.'.'.$fraction : $whole;
    }

    private static function addMinor(string $a, string $b): string
    {
        $a = strrev($a);
        $b = strrev($b);
        $max = max(strlen($a), strlen($b));
        $carry = 0;
        $out = '';

        for ($i = 0; $i < $max; $i++) {
            $sum = $carry + (int) ($a[$i] ?? '0') + (int) ($b[$i] ?? '0');
            $out .= (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        if ($carry > 0) {
            $out .= (string) $carry;
        }

        $result = ltrim(strrev($out), '0');

        return $result === '' ? '0' : $result;
    }

    private static function compareMinor(string $a, string $b): int
    {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        $a = $a === '' ? '0' : $a;
        $b = $b === '' ? '0' : $b;

        if (strlen($a) !== strlen($b)) {
            return strlen($a) <=> strlen($b);
        }

        return strcmp($a, $b);
    }
}
