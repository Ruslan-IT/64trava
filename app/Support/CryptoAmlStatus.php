<?php

namespace App\Support;

/**
 * Shop-side AML lifecycle for an incoming deposit — separate from:
 * - GetBlock riskScore / riskBand
 * - match_status
 * - OrderPayment.status
 *
 * A Low band does NOT guarantee safety; it only means no material indicators
 * in GetBlock's current evaluation (per their docs).
 */
class CryptoAmlStatus
{
    /** Never submitted for screening. */
    public const NONE = 'none';

    /** Queued / eligible for an explicit AML run. */
    public const PENDING = 'pending';

    /** In-flight HTTP check (claim held). */
    public const CHECKING = 'checking';

    /** Shop decision: GetBlock Low (0–24) — still requires manager confirmation. */
    public const CLEAN = 'clean';

    /** Shop decision: manager review is required. This status is not itself a GetBlock Medium band. */
    public const REVIEW = 'review';

    /** Shop decision: GetBlock High / Very high (50–100). */
    public const SUSPICIOUS = 'suspicious';

    /** Transport / API / parse failure — not a clean result. */
    public const ERROR = 'error';

    /** HTTP OK but missing/unusable riskScore — not treated as low risk. */
    public const UNKNOWN = 'unknown';

    /**
     * Outcomes that already consumed a GetBlock billable response.
     * Re-check requires explicit --force (includes UNKNOWN: HTTP OK, unusable score).
     *
     * @return list<string>
     */
    public static function terminalBilled(): array
    {
        return [self::CLEAN, self::REVIEW, self::SUSPICIOUS, self::UNKNOWN];
    }

    /**
     * Safe to retry without --force (no successful billable payload stored).
     *
     * @return list<string>
     */
    public static function retryable(): array
    {
        return [self::NONE, self::PENDING, self::ERROR];
    }

    public static function label(?string $status): string
    {
        return match ($status) {
            self::NONE => 'Не запускалась',
            self::PENDING => 'PENDING — ожидает запуска',
            self::CHECKING => 'CHECKING — выполняется',
            self::CLEAN => 'CLEAN — низкая оценка (не авто-подтверждение)',
            self::REVIEW => 'REVIEW — требуется внимание',
            self::SUSPICIOUS => 'SUSPICIOUS — высокий риск',
            self::ERROR => 'ERROR — проверка не удалась',
            self::UNKNOWN => 'UNKNOWN — результат неопределён',
            default => $status ? (string) $status : '—',
        };
    }

    /**
     * Manager should read GetBlock details before confirming payment.
     */
    public static function requiresManagerAttention(?string $status): bool
    {
        return in_array($status, [self::REVIEW, self::SUSPICIOUS, self::ERROR, self::UNKNOWN], true);
    }

    public static function managerWarning(?string $status): ?string
    {
        return match ($status) {
            self::CLEAN => 'Низкий riskScore GetBlock не означает, что перевод безопасен. Подтверждение оплаты остаётся за менеджером.',
            self::REVIEW => self::reviewWarning(),
            self::SUSPICIOUS => 'Высокий риск. Подтверждайте только после ручной проверки.',
            self::ERROR => 'AML-проверка не удалась. Ошибка API не считается безопасным результатом.',
            self::UNKNOWN => 'Ответ GetBlock без usable riskScore. Не считайте транзакцию безопасной.',
            self::PENDING => 'AML ещё не запускалась. При необходимости запустите платную проверку вручную.',
            self::CHECKING => 'AML-проверка уже выполняется. Дождитесь результата.',
            default => null,
        };
    }

    private static function reviewWarning(): string
    {
        if (! (bool) config('services.getblock_net_aml.score_scale_confirmed', false)) {
            return 'Оценка GetBlock получена. Внутренний статус REVIEW установлен из-за неподтверждённой шкалы риска. Перед подтверждением изучите отчёт. Окончательное решение остаётся за менеджером.';
        }

        return 'Внутренний статус REVIEW. Перед подтверждением изучите отчёт GetBlock. Окончательное решение остаётся за менеджером.';
    }
}
