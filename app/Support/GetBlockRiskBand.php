<?php

namespace App\Support;

/**
 * Official GetBlock Crypto AML risk bands for riskScore 0–100.
 *
 * @see https://docs.getblock.dev/crypto-aml/how-risk-scoring-works
 */
class GetBlockRiskBand
{
    public const LOW = 'low';

    public const MEDIUM = 'medium';

    public const HIGH = 'high';

    /** Official GetBlock riskBand value uses a hyphen. */
    public const VERY_HIGH = 'very-high';

    /**
     * Exact documented thresholds: 0–24 low, 25–49 medium, 50–74 high, 75–100 very high.
     */
    public static function fromScore(int $riskScore): string
    {
        if ($riskScore < 0 || $riskScore > 100) {
            throw new \InvalidArgumentException('riskScore must be 0–100.');
        }

        return match (true) {
            $riskScore <= 24 => self::LOW,
            $riskScore <= 49 => self::MEDIUM,
            $riskScore <= 74 => self::HIGH,
            default => self::VERY_HIGH,
        };
    }

    public static function label(string $band): string
    {
        return match ($band) {
            self::LOW => 'Low',
            self::MEDIUM => 'Medium',
            self::HIGH => 'High',
            self::VERY_HIGH => 'Very high',
            default => $band,
        };
    }
}
