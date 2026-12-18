<?php

namespace App\Services;

use App\Models\CheckoutPaymentMethod;
use App\Models\OrderPayment;
use App\Support\CryptoAmount;
use App\Support\CryptoLog;
use App\Support\OrderPaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ManualCryptoInvoiceService
{
    public const INVOICE_TTL_MINUTES = 60;

    public function __construct(
        private readonly CryptoWalletSettingsService $wallets,
        private readonly ExchangeRateService $exchangeRates,
        private readonly TelegramService $telegram,
        private readonly ManualCryptoManagerNotifyService $managerNotify,
    ) {}

    /**
     * Create a frozen crypto invoice, or reuse an existing one for the same order/asset.
     *
     * @return array{token: string, payment: OrderPayment}
     */
    public function createOrReuse(
        string $orderNumber,
        float $amountRub,
        string $asset,
        CheckoutPaymentMethod $method,
    ): array {
        $asset = $this->normalizeAsset($asset);
        $existing = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->first();

        if ($existing) {
            return $this->reuseExisting($existing, $asset);
        }

        return $this->create($orderNumber, $amountRub, $asset, $method);
    }

    /**
     * Calculate crypto amount once and persist a frozen invoice snapshot.
     *
     * @return array{token: string, payment: OrderPayment}
     */
    public function create(
        string $orderNumber,
        float $amountRub,
        string $asset,
        CheckoutPaymentMethod $method,
    ): array {
        try {
            $asset = $this->normalizeAsset($asset);

            if ($amountRub <= 0 || ! is_finite($amountRub)) {
                throw new RuntimeException('Сумма заказа для криптосчёта должна быть больше нуля.');
            }

            if (! $this->wallets->canAccept($asset)) {
                throw new RuntimeException($this->wallets->unavailableReason($asset));
            }

            $settings = $this->wallets->publicSettings();
            $fx = $this->exchangeRates->rubToUsd($amountRub);

            if (! is_numeric($fx['rate']) || (float) $fx['rate'] <= 0 || ! is_finite((float) $fx['rate'])) {
                throw new RuntimeException('Курс USD/RUB должен быть положительным числом.');
            }

            if (! is_numeric($fx['usd']) || (float) $fx['usd'] <= 0 || ! is_finite((float) $fx['usd'])) {
                throw new RuntimeException('Не удалось рассчитать сумму в USD.');
            }

            if ($asset === CryptoWalletSettingsService::ASSET_USDT) {
                $invoice = $this->buildUsdtInvoice($settings, $fx);
            } else {
                $invoice = $this->buildBtcInvoice($settings, $fx, $amountRub);
            }

            $created = $this->persistUniqueInvoice($orderNumber, $amountRub, $asset, $method, $invoice);

            CryptoLog::info('crypto.invoice.created', [
                'stage' => 'invoice',
                'asset' => $asset,
                'network' => $asset === CryptoWalletSettingsService::ASSET_USDT ? 'trc20' : 'bitcoin',
                'order_number' => $orderNumber,
                'payment_id' => $created['payment']->id,
                'pay_currency' => $invoice['pay_currency'] ?? null,
                'pay_amount' => $invoice['pay_amount'] ?? null,
            ]);

            $this->notifyManagerAboutNewInvoice($created['payment']);

            return $created;
        } catch (Throwable $exception) {
            CryptoLog::error('crypto.invoice.failed', [
                'stage' => 'invoice',
                'asset' => $asset ?? null,
                'order_number' => $orderNumber,
                'exception' => $exception,
                'message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function notifyManagerAboutNewInvoice(OrderPayment $payment): void
    {
        try {
            $result = $this->telegram->sendMessage(
                $payment->manualCryptoCreatedTelegramMessage(),
                null,
                $payment->paymentActionReplyMarkup(),
            );

            $body = json_decode($result['body'] ?? '', true);

            if (($body['ok'] ?? false) !== true) {
                Log::channel('telegram')->error('Telegram не подтвердил уведомление о криптосчёте', [
                    'order_number' => $payment->order_number,
                    'message' => $body['description'] ?? 'unknown',
                ]);
            } else {
                $this->managerNotify->rememberInvoiceMessage($payment, $result);
            }
        } catch (\Throwable $exception) {
            Log::channel('telegram')->error('Не удалось отправить уведомление о криптосчёте', [
                'order_number' => $payment->order_number,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{token: string, payment: OrderPayment}
     */
    private function reuseExisting(OrderPayment $existing, string $asset): array
    {
        $expectedCurrency = $asset === CryptoWalletSettingsService::ASSET_BTC ? 'BTC' : 'USDT';

        if (! $existing->isManualCrypto()) {
            throw new RuntimeException('Для этого заказа уже создан платёж другого типа.');
        }

        if (strtoupper((string) $existing->pay_currency) !== $expectedCurrency) {
            throw new RuntimeException('Для этого заказа уже создан криптосчёт в другой валюте.');
        }

        $token = Str::random(64);
        $existing->forceFill([
            'access_token_hash' => hash('sha256', $token),
        ])->save();

        return [
            'token' => $token,
            'payment' => $existing->fresh(),
        ];
    }

    private function normalizeAsset(string $asset): string
    {
        $asset = strtolower(trim($asset));

        if (! in_array($asset, [CryptoWalletSettingsService::ASSET_BTC, CryptoWalletSettingsService::ASSET_USDT], true)) {
            throw new RuntimeException('Поддерживаются только BTC и USDT TRC-20.');
        }

        return $asset;
    }

    public static function assetForPaymentMethodSlug(string $slug): ?string
    {
        return match ($slug) {
            OrderPayment::METHOD_CRYPTO_BTC => CryptoWalletSettingsService::ASSET_BTC,
            OrderPayment::METHOD_CRYPTO_USDT => CryptoWalletSettingsService::ASSET_USDT,
            default => null,
        };
    }

    /**
     * @param  array{usd: float, rate: float, base_rate: float, markup_percent: float, source: string, fetched_at: mixed, mode: string}  $fx
     * @param  array{btc_address: string, usdt_address: string, btc_usd_rate: float|null}  $settings
     * @return array<string, mixed>
     */
    private function buildUsdtInvoice(array $settings, array $fx): array
    {
        $payAmount = number_format((float) $fx['usd'], 2, '.', '');

        if ((float) $payAmount <= 0) {
            throw new RuntimeException('Сумма USDT должна быть больше нуля.');
        }

        return [
            'asset' => CryptoWalletSettingsService::ASSET_USDT,
            'network' => 'TRC-20',
            'wallet_address' => $settings['usdt_address'],
            'pay_currency' => 'USDT',
            'pay_amount' => $payAmount,
            'base_pay_amount' => $payAmount,
            'amount_usd' => (float) $payAmount,
            'fx_rate' => (float) $fx['rate'],
            'fx_base_rate' => (float) $fx['base_rate'],
            'fx_markup_percent' => (float) $fx['markup_percent'],
            'fx_source' => (string) $fx['source'],
            'fx_fetched_at' => $fx['fetched_at'],
            'fx_mode' => $fx['mode'] ?? null,
            'btc_usd_rate' => null,
        ];
    }

    /**
     * @param  array{usd: float, rate: float, base_rate: float, markup_percent: float, source: string, fetched_at: mixed, mode: string}  $fx
     * @param  array{btc_address: string, usdt_address: string, btc_usd_rate: float|null}  $settings
     * @return array<string, mixed>
     */
    private function buildBtcInvoice(array $settings, array $fx, float $amountRub): array
    {
        $btcUsdRate = $settings['btc_usd_rate'] ?? null;

        if (! is_numeric($btcUsdRate) || (float) $btcUsdRate <= 0 || ! is_finite((float) $btcUsdRate)) {
            throw new RuntimeException('Ручной курс BTC/USD должен быть положительным числом.');
        }

        $btcUsdRate = (float) $btcUsdRate;
        $usdExact = $amountRub / (float) $fx['rate'];
        $btcAmount = round($usdExact / $btcUsdRate, 8);
        $payAmount = number_format($btcAmount, 8, '.', '');

        if ((float) $payAmount <= 0) {
            throw new RuntimeException('Сумма BTC должна быть больше нуля.');
        }

        return [
            'asset' => CryptoWalletSettingsService::ASSET_BTC,
            'network' => 'Bitcoin',
            'wallet_address' => $settings['btc_address'],
            'pay_currency' => 'BTC',
            'pay_amount' => $payAmount,
            'base_pay_amount' => $payAmount,
            'amount_usd' => round($usdExact, 2),
            'fx_rate' => (float) $fx['rate'],
            'fx_base_rate' => (float) $fx['base_rate'],
            'fx_markup_percent' => (float) $fx['markup_percent'],
            'fx_source' => (string) $fx['source'],
            'fx_fetched_at' => $fx['fetched_at'],
            'fx_mode' => $fx['mode'] ?? null,
            'btc_usd_rate' => $btcUsdRate,
        ];
    }

    /**
     * Serialize invoice creation for one asset+address, then persist a unique open amount.
     *
     * @param  array<string, mixed>  $invoice
     * @return array{token: string, payment: OrderPayment}
     */
    private function persistUniqueInvoice(
        string $orderNumber,
        float $amountRub,
        string $asset,
        CheckoutPaymentMethod $method,
        array $invoice,
    ): array {
        $address = trim((string) ($invoice['wallet_address'] ?? ''));
        $lockName = 'ci_'.substr(sha1($asset.'|'.$address), 0, 40);
        $locked = DB::selectOne('SELECT GET_LOCK(?, 15) AS acquired', [$lockName]);

        if ((int) ($locked->acquired ?? 0) !== 1) {
            throw new RuntimeException('Не удалось зарезервировать уникальную сумму криптосчёта. Повторите оформление.');
        }

        try {
            return DB::transaction(function () use ($orderNumber, $amountRub, $asset, $method, $invoice, $address) {
                $decimals = CryptoAmount::invoiceDecimals($asset);
                $baseAmount = CryptoAmount::normalize((string) $invoice['pay_amount'], $decimals);

                if ($baseAmount === null) {
                    throw new RuntimeException('Некорректная сумма криптосчёта.');
                }

                $uniqueAmount = $this->nextFreePayAmount($asset, $address, $baseAmount, $decimals);
                $invoice['base_pay_amount'] = $baseAmount;
                $invoice['pay_amount'] = $uniqueAmount;
                $invoice['expires_at'] = now()->addMinutes(self::INVOICE_TTL_MINUTES);

                return OrderPayment::createManualCryptoPending(
                    orderNumber: $orderNumber,
                    amountRub: $amountRub,
                    method: $method,
                    invoice: $invoice,
                );
            });
        } finally {
            DB::select('SELECT RELEASE_LOCK(?)', [$lockName]);
        }
    }

    private function nextFreePayAmount(string $asset, string $address, string $baseAmount, int $decimals): string
    {
        $currency = $asset === CryptoWalletSettingsService::ASSET_BTC ? 'BTC' : 'USDT';
        $occupied = [];

        $openAmounts = OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_MANUAL_CRYPTO)
            ->whereIn('status', [
                OrderPaymentStatus::PENDING,
                OrderPaymentStatus::UNDERPAID,
            ])
            ->where('pay_currency', $currency)
            ->where('payment_details->wallet_address', $address)
            ->lockForUpdate()
            ->pluck('pay_amount');

        foreach ($openAmounts as $amount) {
            $normalized = CryptoAmount::normalize((string) $amount, $decimals);
            if ($normalized !== null) {
                $occupied[$normalized] = true;
            }
        }

        $candidate = $baseAmount;
        for ($i = 0; $i < 10000; $i++) {
            if (! isset($occupied[$candidate])) {
                return $candidate;
            }

            $candidate = CryptoAmount::addSteps($candidate, $decimals, 1);
        }

        throw new RuntimeException('Не удалось подобрать свободную сумму криптосчёта.');
    }
}
