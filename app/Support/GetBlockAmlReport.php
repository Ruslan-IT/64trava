<?php

namespace App\Support;

/**
 * Read-only view of a stored GetBlock.net AML payload.
 * Values are never invented: missing keys stay null and render as "Нет данных".
 */
class GetBlockAmlReport
{
    public const NO_DATA = 'Нет данных';

    /**
     * @return array<string, array{title: string, hint: string, tone: string}>
     */
    public static function signalCatalog(): array
    {
        return [
            'atm' => ['title' => 'Банкомат', 'hint' => 'Связь с криптоматами.', 'tone' => 'info'],
            'child_exploitation' => ['title' => 'Эксплуатация детей', 'hint' => 'Связь с материалами эксплуатации детей.', 'tone' => 'risk'],
            'dark_market' => ['title' => 'Тёмный рынок', 'hint' => 'Связь с нелегальными торговыми площадками.', 'tone' => 'risk'],
            'dark_service' => ['title' => 'Тёмный сервис', 'hint' => 'Связь с сервисами даркнета.', 'tone' => 'risk'],
            'enforcement_action' => ['title' => 'Действия регуляторов', 'hint' => 'Связь с адресами, попавшими под меры правоохранительных органов.', 'tone' => 'risk'],
            'exchange_fraudulent' => ['title' => 'Мошенническая биржа', 'hint' => 'Связь с биржей, отмеченной как мошенническая.', 'tone' => 'risk'],
            'exchange_licensed' => ['title' => 'Лицензированная биржа', 'hint' => 'Выявлена связь с регулируемой криптобиржей.', 'tone' => 'info'],
            'exchange_unlicensed' => ['title' => 'Нелицензированная биржа', 'hint' => 'Связь с биржей без подтверждённой лицензии.', 'tone' => 'caution'],
            'exchange_mlrisk_high' => ['title' => 'Биржа с высоким риском отмывания', 'hint' => 'Связь с биржей высокого риска отмывания средств.', 'tone' => 'risk'],
            'exchange_mlrisk_low' => ['title' => 'Биржа с низким риском отмывания', 'hint' => 'Связь с биржей низкого риска отмывания средств.', 'tone' => 'info'],
            'exchange_mlrisk_moderate' => ['title' => 'Биржа с умеренным риском отмывания', 'hint' => 'Связь с биржей умеренного риска отмывания средств.', 'tone' => 'caution'],
            'exchange_mlrisk_veryhigh' => ['title' => 'Биржа с очень высоким риском отмывания', 'hint' => 'Связь с биржей очень высокого риска отмывания средств.', 'tone' => 'risk'],
            'gambling' => ['title' => 'Гемблинг', 'hint' => 'Связь с азартными сервисами.', 'tone' => 'caution'],
            'illegal_service' => ['title' => 'Нелегальный сервис', 'hint' => 'Связь с сервисом, отмеченным как незаконный.', 'tone' => 'risk'],
            'liquidity_pools' => ['title' => 'Пулы ликвидности', 'hint' => 'Связь с пулами ликвидности.', 'tone' => 'info'],
            'marketplace' => ['title' => 'Маркетплейс', 'hint' => 'Связь с торговой площадкой.', 'tone' => 'info'],
            'miner' => ['title' => 'Майнер', 'hint' => 'Связь с майнингом.', 'tone' => 'info'],
            'mixer' => ['title' => 'Миксер', 'hint' => 'Использование сервисов для смешивания криптовалют.', 'tone' => 'risk'],
            'other' => ['title' => 'Прочее', 'hint' => 'Источник, который провайдер отнёс к категории other.', 'tone' => 'info'],
            'p2p_exchange_licensed' => ['title' => 'Лицензированный P2P-обмен', 'hint' => 'Связь с лицензированным P2P-обменником.', 'tone' => 'info'],
            'p2p_exchange_unlicensed' => ['title' => 'Нелицензированный P2P-обмен', 'hint' => 'Связь с P2P-обменником без подтверждённой лицензии.', 'tone' => 'caution'],
            'p2p_exchange_mlrisk_high' => ['title' => 'P2P с высоким риском отмывания', 'hint' => 'Связь с P2P-сервисом высокого риска отмывания.', 'tone' => 'risk'],
            'p2p_exchange_mlrisk_low' => ['title' => 'P2P с низким риском отмывания', 'hint' => 'Связь с P2P-сервисом низкого риска отмывания.', 'tone' => 'info'],
            'payment' => ['title' => 'Платёжный сервис', 'hint' => 'Связь с платёжным сервисом.', 'tone' => 'info'],
            'ransom' => ['title' => 'Вымогательство', 'hint' => 'Связь с адресами вымогателей.', 'tone' => 'risk'],
            'sanctions' => ['title' => 'Санкции', 'hint' => 'Связь с адресами или лицами из санкционных списков.', 'tone' => 'risk'],
            'scam' => ['title' => 'Мошенничество', 'hint' => 'Связь с известными мошенническими адресами.', 'tone' => 'risk'],
            'seized_assets' => ['title' => 'Изъятые активы', 'hint' => 'Связь с активами, изъятыми по решению органов.', 'tone' => 'risk'],
            'stolen_coins' => ['title' => 'Украденные монеты', 'hint' => 'Связь с похищенными средствами.', 'tone' => 'risk'],
            'terrorism_financing' => ['title' => 'Финансирование терроризма', 'hint' => 'Связь с финансированием терроризма.', 'tone' => 'risk'],
            'wallet' => ['title' => 'Кошелёк', 'hint' => 'Связь с обычным кошельком.', 'tone' => 'info'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    public static function check(?array $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $nested = data_get($payload, 'result.check');
        if (is_array($nested)) {
            return $nested;
        }

        if (is_array($payload['check'] ?? null)) {
            return $payload['check'];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function field(?array $payload, string $path): mixed
    {
        $check = self::check($payload);
        if (array_key_exists($path, $check)) {
            return $check[$path];
        }

        $value = data_get($check, $path);
        if ($value !== null) {
            return $value;
        }

        return is_array($payload) ? data_get($payload, $path) : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public static function signals(?array $payload): ?array
    {
        $signals = data_get(self::check($payload), 'report.signals');

        return is_array($signals) ? $signals : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return list<array{key: string, title: string|null, hint: string|null, value: mixed, display: string, tone: string}>
     */
    public static function signalRows(?array $payload): array
    {
        $signals = self::signals($payload);
        if ($signals === null) {
            return [];
        }

        $catalog = self::signalCatalog();
        $rows = [];

        foreach ($signals as $key => $value) {
            $key = (string) $key;
            $meta = $catalog[$key] ?? null;
            $rows[] = [
                'key' => $key,
                'title' => $meta['title'] ?? null,
                'hint' => $meta['hint'] ?? null,
                'value' => $value,
                'display' => self::display($value),
                'tone' => self::signalTone($value, $meta['tone'] ?? 'info'),
            ];
        }

        return $rows;
    }

    public static function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::NO_DATA;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return is_string($encoded) && $encoded !== '' ? $encoded : self::NO_DATA;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return self::NO_DATA;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function prettyJson(?array $payload): string
    {
        if (! is_array($payload)) {
            return self::NO_DATA;
        }

        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : self::NO_DATA;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function link(?array $payload, string $key): ?string
    {
        $value = self::field($payload, $key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function apiStatus(?array $payload): ?string
    {
        $status = self::check($payload)['status'] ?? null;

        return is_string($status) && $status !== '' ? $status : null;
    }

    /**
     * Technical currency code returned by GetBlock. This is not the payment asset.
     *
     * @param  array<string, mixed>|null  $payload
     */
    public static function providerCurrency(?array $payload): ?string
    {
        $currency = self::check($payload)['currency'] ?? null;

        return is_string($currency) && $currency !== '' ? $currency : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function counterpartyName(?array $payload): ?string
    {
        $counterparty = self::check($payload)['counterparty'] ?? null;
        if (is_string($counterparty) && trim($counterparty) !== '') {
            return trim($counterparty);
        }
        if (! is_array($counterparty)) {
            return null;
        }

        foreach (['name', 'id', 'slug'] as $key) {
            $value = $counterparty[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function counterpartyType(?array $payload): ?string
    {
        $counterparty = self::check($payload)['counterparty'] ?? null;
        if (! is_array($counterparty)) {
            return null;
        }

        $type = $counterparty['type'] ?? null;

        return is_string($type) && trim($type) !== '' ? trim($type) : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public static function counterpartyTypeLabel(?array $payload): string
    {
        $type = self::counterpartyType($payload);
        if ($type === null) {
            return self::NO_DATA;
        }

        return self::signalCatalog()[$type]['title'] ?? $type;
    }

    /**
     * Payment asset and network for the saved check. Never substitutes the GetBlock chain code.
     *
     * @param  array<string, mixed>|null  $requestContext
     */
    public static function requestedAssetNetworkLabel(?array $requestContext, ?string $asset = null, ?string $network = null): string
    {
        $currency = is_array($requestContext) ? ($requestContext['currency'] ?? null) : null;
        $currency = is_string($currency) ? strtoupper(trim($currency)) : '';

        $fromRequest = match ($currency) {
            'USDT_TRC20', 'USDTTRC20' => 'USDT (TRON TRC-20)',
            'BTC' => 'BTC (Bitcoin)',
            default => null,
        };
        if ($fromRequest !== null) {
            return $fromRequest;
        }

        $asset = strtolower(trim((string) $asset));
        if ($asset === 'usdt') {
            return 'USDT (TRON TRC-20)';
        }
        if ($asset === 'btc') {
            return 'BTC (Bitcoin)';
        }

        return self::NO_DATA;
    }

    /**
     * Display GetBlock score and band only when the band is unambiguous.
     * Score 0 is Low on both a 0–1 and a 0–100 scale. Values above 1 cannot be a 0–1 fraction.
     */
    public static function riskAssessmentLabel(mixed $score): string
    {
        if (! is_numeric($score)) {
            return self::NO_DATA;
        }

        $number = $score + 0;
        $shown = self::formatScore($number);
        if (! self::riskBandIsReliable($number)) {
            return $shown;
        }

        $rounded = (int) round((float) $number);
        if ($rounded < 0 || $rounded > 100) {
            return $shown;
        }

        return GetBlockRiskBand::label(GetBlockRiskBand::fromScore($rounded)).' ('.$shown.')';
    }

    public static function riskBandIsReliable(int|float $score): bool
    {
        if ($score < 0 || $score > 100) {
            return false;
        }

        if ((float) $score === 0.0) {
            return true;
        }

        if ((bool) config('services.getblock_net_aml.score_scale_confirmed', false)) {
            return true;
        }

        return (float) $score > 1.0;
    }

    private static function formatScore(int|float $score): string
    {
        if (abs((float) $score - round((float) $score)) < 0.00001) {
            return (string) (int) round((float) $score);
        }

        return rtrim(rtrim(sprintf('%.8F', (float) $score), '0'), '.');
    }

    private static function signalTone(mixed $value, string $meaning): string
    {
        if ($value === null || $value === '') {
            return 'missing';
        }

        if (is_numeric($value) && (float) $value === 0.0) {
            return 'zero';
        }

        return $meaning;
    }
}
