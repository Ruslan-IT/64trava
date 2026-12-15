<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class CryptoWalletSettingsService
{
    public const CACHE_KEY = 'payment_gateway_settings.manual_crypto';

    public const ASSET_BTC = 'btc';

    public const ASSET_USDT = 'usdt';

    /**
     * @return array{
     *     is_enabled: bool,
     *     btc_enabled: bool,
     *     usdt_enabled: bool,
     *     btc_address: string,
     *     usdt_address: string,
     *     btc_usd_rate: float|null
     * }
     */
    public function publicSettings(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $record = $this->record();
            $meta = is_array($record?->meta) ? $record->meta : [];

            $btcRate = data_get($meta, 'btc_usd_rate');

            return [
                'is_enabled' => (bool) ($record?->is_enabled ?? false),
                'btc_enabled' => (bool) data_get($meta, 'btc_enabled', false),
                'usdt_enabled' => (bool) data_get($meta, 'usdt_enabled', false),
                'btc_address' => trim((string) data_get($meta, 'btc_address', '')),
                'usdt_address' => trim((string) data_get($meta, 'usdt_address', '')),
                'btc_usd_rate' => is_numeric($btcRate) && is_finite((float) $btcRate) && (float) $btcRate > 0
                ? (float) $btcRate
                : null,
            ];
        });
    }

    public function canAcceptBtc(): bool
    {
        $settings = $this->publicSettings();

        return $settings['btc_enabled']
            && $this->isValidBtcAddress($settings['btc_address'])
            && is_numeric($settings['btc_usd_rate'])
            && (float) $settings['btc_usd_rate'] > 0;
    }

    public function canAcceptUsdt(): bool
    {
        $settings = $this->publicSettings();

        return $settings['usdt_enabled']
            && $this->isValidUsdtTrc20Address($settings['usdt_address']);
    }

    public function canAccept(string $asset): bool
    {
        return match ($asset) {
            self::ASSET_BTC => $this->canAcceptBtc(),
            self::ASSET_USDT => $this->canAcceptUsdt(),
            default => false,
        };
    }

    public function unavailableReason(string $asset): string
    {
        $settings = $this->publicSettings();

        if ($asset === self::ASSET_BTC) {
            if (! $settings['btc_enabled']) {
                return 'Приём BTC временно отключён.';
            }
            if (! $this->isValidBtcAddress($settings['btc_address'])) {
                return 'Приём BTC недоступен: не задан корректный Bitcoin-адрес.';
            }
            if (! is_numeric($settings['btc_usd_rate']) || (float) $settings['btc_usd_rate'] <= 0) {
                return 'Приём BTC недоступен: не задан ручной курс BTC/USD.';
            }

            return 'Приём BTC недоступен.';
        }

        if ($asset === self::ASSET_USDT) {
            if (! $settings['usdt_enabled']) {
                return 'Приём USDT TRC-20 временно отключён.';
            }
            if (! $this->isValidUsdtTrc20Address($settings['usdt_address'])) {
                return 'Приём USDT TRC-20 недоступен: не задан корректный адрес TRON.';
            }

            return 'Приём USDT TRC-20 недоступен.';
        }

        return 'Выбранная криптовалюта недоступна.';
    }

    /**
     * @param  array{
     *     btc_enabled?: bool,
     *     usdt_enabled?: bool,
     *     btc_address?: string|null,
     *     usdt_address?: string|null,
     *     btc_usd_rate?: float|int|string|null
     * }  $input
     */
    public function update(array $input): PaymentGatewaySetting
    {
        $btcEnabled = (bool) ($input['btc_enabled'] ?? false);
        $usdtEnabled = (bool) ($input['usdt_enabled'] ?? false);
        $btcAddress = trim((string) ($input['btc_address'] ?? ''));
        $usdtAddress = trim((string) ($input['usdt_address'] ?? ''));

        $normalizedBtcRate = $this->normalizeBtcUsdRate($input['btc_usd_rate'] ?? null);

        if ($btcAddress !== '' && ! $this->isValidBtcAddress($btcAddress)) {
            throw new RuntimeException('Укажите корректный Bitcoin-адрес (bc1, 1 или 3).');
        }

        if ($usdtAddress !== '' && ! $this->isValidUsdtTrc20Address($usdtAddress)) {
            throw new RuntimeException('Укажите корректный адрес USDT в сети TRC-20 (TRON).');
        }

        if ($btcEnabled) {
            if (! $this->isValidBtcAddress($btcAddress)) {
                throw new RuntimeException('Чтобы включить BTC, укажите корректный Bitcoin-адрес.');
            }
            if ($normalizedBtcRate === null) {
                throw new RuntimeException('Чтобы включить BTC, укажите ручной курс BTC/USD.');
            }
        }

        if ($usdtEnabled && ! $this->isValidUsdtTrc20Address($usdtAddress)) {
            throw new RuntimeException('Чтобы включить USDT TRC-20, укажите корректный адрес TRON.');
        }

        $record = PaymentGatewaySetting::query()->firstOrNew([
            'gateway' => PaymentGatewaySetting::GATEWAY_MANUAL_CRYPTO,
        ]);

        $record->is_enabled = $btcEnabled || $usdtEnabled;
        $record->base_url = null;
        $record->meta = [
            'btc_enabled' => $btcEnabled,
            'usdt_enabled' => $usdtEnabled,
            'btc_address' => $btcAddress,
            'usdt_address' => $usdtAddress,
            'btc_usd_rate' => $normalizedBtcRate,
        ];

        $record->save();
        $this->forgetCache();

        // Start/refresh monitor windows for configured shop addresses (does not wipe tx history).
        app(CryptoAddressMonitorService::class)->syncFromWalletSettings([
            'btc_address' => $btcAddress,
            'usdt_address' => $usdtAddress,
        ]);

        return $record->fresh();
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isValidBtcAddress(string $address): bool
    {
        $address = trim($address);

        if ($address === '') {
            return false;
        }

        if (preg_match('/^[13]/', $address) === 1) {
            return $this->isValidBtcBase58Address($address);
        }

        return $this->isValidBtcBech32Address($address);
    }

    public function isValidUsdtTrc20Address(string $address): bool
    {
        $address = trim($address);

        if (preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $address) !== 1) {
            return false;
        }

        $payload = $this->base58CheckPayload($address);

        return is_string($payload)
            && strlen($payload) === 21
            && $payload[0] === "\x41";
    }

    /**
     * Empty and null are allowed. A filled value must be a finite number greater than zero,
     * even when BTC acceptance is disabled.
     */
    private function normalizeBtcUsdRate(mixed $btcRate): ?float
    {
        if (is_string($btcRate)) {
            $btcRate = trim($btcRate);
        }

        if ($btcRate === null || $btcRate === '') {
            return null;
        }

        if (is_bool($btcRate) || ! is_numeric($btcRate)) {
            throw new RuntimeException('Ручной курс BTC/USD должен быть положительным числом.');
        }

        $value = (float) $btcRate;

        if (! is_finite($value) || $value <= 0) {
            throw new RuntimeException('Ручной курс BTC/USD должен быть больше нуля.');
        }

        return $value;
    }

    private function isValidBtcBase58Address(string $address): bool
    {
        if (preg_match('/^[13][a-km-zA-HJ-NP-Z1-9]{25,34}$/', $address) !== 1) {
            return false;
        }

        $payload = $this->base58CheckPayload($address);

        if (! is_string($payload) || strlen($payload) !== 21) {
            return false;
        }

        $version = $payload[0];

        return ($address[0] === '1' && $version === "\x00")
            || ($address[0] === '3' && $version === "\x05");
    }

    private function isValidBtcBech32Address(string $address): bool
    {
        if (preg_match('/[A-Z]/', $address) === 1 && preg_match('/[a-z]/', $address) === 1) {
            return false;
        }

        $address = strtolower($address);
        $separator = strrpos($address, '1');

        if ($separator === false || $separator < 1 || ($separator + 7) > strlen($address)) {
            return false;
        }

        $hrp = substr($address, 0, $separator);

        if ($hrp !== 'bc') {
            return false;
        }

        $charset = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $data = [];

        for ($i = $separator + 1, $length = strlen($address); $i < $length; $i++) {
            $index = strpos($charset, $address[$i]);

            if ($index === false) {
                return false;
            }

            $data[] = $index;
        }

        if (count($data) < 7) {
            return false;
        }

        $version = $data[0];

        if ($version > 16) {
            return false;
        }

        $checksum = $this->bech32Polymod(array_merge($this->bech32HrpExpand($hrp), $data));
        $expected = $version === 0 ? 1 : 0x2bc830a3;

        if ($checksum !== $expected) {
            return false;
        }

        $program = $this->convertBits(array_slice($data, 1, -6), 5, 8, false);

        if ($program === null) {
            return false;
        }

        $programLength = count($program);

        if ($programLength < 2 || $programLength > 40) {
            return false;
        }

        if ($version === 0) {
            return in_array($programLength, [20, 32], true);
        }

        if ($version === 1) {
            return $programLength === 32;
        }

        return true;
    }

    /**
     * @return string|null Payload without the 4-byte checksum.
     */
    private function base58CheckPayload(string $address): ?string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $bytes = [0];

        for ($i = 0, $length = strlen($address); $i < $length; $i++) {
            $carry = strpos($alphabet, $address[$i]);

            if ($carry === false) {
                return null;
            }

            for ($j = 0, $size = count($bytes); $j < $size; $j++) {
                $carry += $bytes[$j] * 58;
                $bytes[$j] = $carry % 256;
                $carry = intdiv($carry, 256);
            }

            while ($carry > 0) {
                $bytes[] = $carry % 256;
                $carry = intdiv($carry, 256);
            }
        }

        $leadingZeros = 0;

        for ($i = 0, $length = strlen($address); $i < $length && $address[$i] === '1'; $i++) {
            $leadingZeros++;
        }

        $raw = str_repeat("\x00", $leadingZeros);

        for ($i = count($bytes) - 1; $i >= 0; $i--) {
            $raw .= chr($bytes[$i]);
        }

        if (strlen($raw) < 5) {
            return null;
        }

        $payload = substr($raw, 0, -4);
        $checksum = substr($raw, -4);
        $hash = hash('sha256', hash('sha256', $payload, true), true);

        if (! hash_equals($checksum, substr($hash, 0, 4))) {
            return null;
        }

        return $payload;
    }

    /**
     * @param  list<int>  $values
     */
    private function bech32Polymod(array $values): int
    {
        $generators = [0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3];
        $checksum = 1;

        foreach ($values as $value) {
            $top = $checksum >> 25;
            $checksum = (($checksum & 0x1ffffff) << 5) ^ $value;

            for ($i = 0; $i < 5; $i++) {
                if ((($top >> $i) & 1) === 1) {
                    $checksum ^= $generators[$i];
                }
            }
        }

        return $checksum;
    }

    /**
     * @return list<int>
     */
    private function bech32HrpExpand(string $hrp): array
    {
        $expanded = [];
        $length = strlen($hrp);

        for ($i = 0; $i < $length; $i++) {
            $expanded[] = ord($hrp[$i]) >> 5;
        }

        $expanded[] = 0;

        for ($i = 0; $i < $length; $i++) {
            $expanded[] = ord($hrp[$i]) & 31;
        }

        return $expanded;
    }

    /**
     * @param  list<int>  $data
     * @return list<int>|null
     */
    private function convertBits(array $data, int $fromBits, int $toBits, bool $pad): ?array
    {
        $accumulator = 0;
        $bits = 0;
        $maxValue = (1 << $toBits) - 1;
        $result = [];

        foreach ($data as $value) {
            if ($value < 0 || ($value >> $fromBits) !== 0) {
                return null;
            }

            $accumulator = ($accumulator << $fromBits) | $value;
            $bits += $fromBits;

            while ($bits >= $toBits) {
                $bits -= $toBits;
                $result[] = ($accumulator >> $bits) & $maxValue;
            }
        }

        if ($pad) {
            if ($bits > 0) {
                $result[] = ($accumulator << ($toBits - $bits)) & $maxValue;
            }
        } elseif ($bits >= $fromBits || (($accumulator << ($toBits - $bits)) & $maxValue) !== 0) {
            return null;
        }

        return $result;
    }

    private function record(): ?PaymentGatewaySetting
    {
        return PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_MANUAL_CRYPTO)
            ->first();
    }
}
