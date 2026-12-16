<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Structured crypto payment logs (observability only — no secrets).
 */
final class CryptoLog
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function info(string $event, array $context = []): void
    {
        Log::info($event, self::normalize($event, $context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function warning(string $event, array $context = []): void
    {
        Log::warning($event, self::normalize($event, $context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function error(string $event, array $context = []): void
    {
        Log::error($event, self::normalize($event, $context));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function normalize(string $event, array $context): array
    {
        $context['event'] = $context['event'] ?? $event;

        if (isset($context['exception']) && $context['exception'] instanceof Throwable) {
            $throwable = $context['exception'];
            $context['exception'] = $throwable::class;
            $context['message'] = $context['message'] ?? $throwable->getMessage();
        }

        // Never accept obvious secret keys if passed by mistake.
        unset(
            $context['api_token'],
            $context['token'],
            $context['authorization'],
            $context['Authorization'],
            $context['password'],
            $context['seed'],
            $context['private_key'],
            $context['response_payload'],
            $context['body'],
        );

        return $context;
    }
}
