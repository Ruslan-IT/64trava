<?php

namespace App\Models;

use App\Support\CryptoAmlStatus;
use App\Support\OrderPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OrderPayment extends Model
{
    public const METHOD_CARD_SBP = 'card-sbp';

    public const METHOD_CRYPTO = 'crypto';

    public const METHOD_CRYPTO_BTC = 'crypto-btc';

    public const METHOD_CRYPTO_USDT = 'crypto-usdt';

    public const METHOD_CRYPTO_FLOWPAY = 'crypto-flowpay';

    public const PROVIDER_MANUAL = 'manual';

    public const PROVIDER_MANUAL_CRYPTO = 'manual_crypto';

    public const PROVIDER_FLOWPAY = 'flowpay';

    protected $fillable = [
        'order_number',
        'amount',
        'payment_method',
        'provider',
        'external_id',
        'hosted_url',
        'charge_amount',
        'charge_currency',
        'fx_rate',
        'fx_source',
        'fx_fetched_at',
        'pay_currency',
        'pay_amount',
        'expires_at',
        'status',
        'access_token_hash',
        'payment_details',
        'receipt_path',
        'receipt_uploaded_at',
        'rejection_reason',
        'paid_at',
        'confirmed_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'charge_amount' => 'decimal:2',
        'fx_rate' => 'decimal:6',
        'payment_details' => 'array',
        'receipt_uploaded_at' => 'datetime',
        'fx_fetched_at' => 'datetime',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cryptoIncomingTransactions(): HasMany
    {
        return $this->hasMany(CryptoIncomingTransaction::class);
    }

    public function latestCryptoIncoming(): HasOne
    {
        return $this->hasOne(CryptoIncomingTransaction::class)->latestOfMany('matched_at');
    }

    public function primaryCryptoIncoming(): ?CryptoIncomingTransaction
    {
        $related = $this->relationLoaded('cryptoIncomingTransactions')
            ? $this->cryptoIncomingTransactions
            : $this->cryptoIncomingTransactions()->orderByDesc('matched_at')->orderByDesc('id')->get();

        return $related->first(fn (CryptoIncomingTransaction $tx) => $tx->isAssigned())
            ?? $related->first();
    }

    /**
     * Warning text when confirming a crypto payment that has elevated AML signals.
     */
    public function cryptoConfirmWarning(): ?string
    {
        if (! $this->isManualCrypto()) {
            return null;
        }

        $incoming = $this->primaryCryptoIncoming();
        if ($incoming === null) {
            return 'Входящая криптотранзакция ещё не сопоставлена. Подтверждайте только если уверены в поступлении.';
        }

        if ($incoming->aml_status === CryptoAmlStatus::CHECKING) {
            return CryptoAmlStatus::managerWarning(CryptoAmlStatus::CHECKING)
                ?? 'AML-проверка ещё выполняется. Дождитесь результата или подтвердите осознанно.';
        }

        if (CryptoAmlStatus::requiresManagerAttention($incoming->aml_status)) {
            return CryptoAmlStatus::managerWarning($incoming->aml_status)
                ?? 'Проверьте результат AML перед подтверждением.';
        }

        if ($incoming->aml_status === CryptoAmlStatus::CLEAN) {
            return CryptoAmlStatus::managerWarning(CryptoAmlStatus::CLEAN);
        }

        if (in_array($incoming->aml_status, [CryptoAmlStatus::NONE, CryptoAmlStatus::PENDING], true)) {
            return CryptoAmlStatus::managerWarning(CryptoAmlStatus::PENDING);
        }

        return null;
    }

    public function statusLabel(): string
    {
        return OrderPaymentStatus::label($this->status);
    }

    public function isFlowPay(): bool
    {
        return $this->provider === self::PROVIDER_FLOWPAY
            || $this->payment_method === self::METHOD_CRYPTO_FLOWPAY;
    }

    public function isManualCrypto(): bool
    {
        return $this->provider === self::PROVIDER_MANUAL_CRYPTO;
    }

    public function allowsReceiptUpload(): bool
    {
        if ($this->isFlowPay() || $this->isManualCrypto()) {
            return false;
        }

        return in_array($this->status, [
            OrderPaymentStatus::PENDING,
            OrderPaymentStatus::REJECTED,
        ], true);
    }

    public function canBeConfirmed(): bool
    {
        if ($this->isFlowPay()) {
            return false;
        }

        if ($this->isManualCrypto()) {
            if ($this->status === OrderPaymentStatus::PENDING) {
                return true;
            }

            return $this->status === OrderPaymentStatus::EXPIRED
                && $this->primaryCryptoIncoming()?->isAssigned() === true;
        }

        return $this->status === OrderPaymentStatus::REVIEW
            && filled($this->receipt_path);
    }

    public function canBeRejected(): bool
    {
        if ($this->isFlowPay()) {
            return false;
        }

        if ($this->isManualCrypto()) {
            if ($this->status === OrderPaymentStatus::PENDING) {
                return true;
            }

            return $this->status === OrderPaymentStatus::EXPIRED
                && $this->primaryCryptoIncoming()?->isAssigned() === true;
        }

        return $this->status === OrderPaymentStatus::REVIEW
            && filled($this->receipt_path);
    }

    public function manualCryptoCreatedTelegramMessage(): string
    {
        $currency = strtoupper((string) $this->pay_currency);
        $network = (string) data_get($this->payment_details, 'network', '');
        if ($currency === 'USDT') {
            $network = 'TRON (TRC-20)';
        } elseif ($network === '') {
            $network = 'Bitcoin';
        }

        $amountRub = number_format((float) $this->amount, 0, ',', ' ');
        $createdAt = $this->created_at?->format('d.m.Y H:i') ?? now()->format('d.m.Y H:i');
        $address = (string) data_get($this->payment_details, 'wallet_address', '');

        return "Новый криптосчёт\n"
            ."Заказ: {$this->order_number}\n"
            ."Сумма заказа: {$amountRub} ₽\n"
            ."Валюта: {$currency}\n"
            ."К оплате: {$this->pay_amount} {$currency}\n"
            ."Сеть: {$network}\n"
            ."Адрес: {$address}\n"
            ."Создан: {$createdAt}"
            .($this->expires_at ? "\nДействует до: ".$this->expires_at->format('d.m.Y H:i') : '');
    }

    /**
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}
     */
    public function paymentActionReplyMarkup(): array
    {
        return [
            'inline_keyboard' => [
                [
                    [
                        'text' => 'Оплата принята',
                        'callback_data' => 'payment:confirm:'.$this->id,
                    ],
                ],
                [
                    [
                        'text' => 'Оплата отклонена',
                        'callback_data' => 'payment:reject:'.$this->id,
                    ],
                ],
            ],
        ];
    }

    public function tokenMatches(string $plainToken): bool
    {
        if ($plainToken === '' || $this->access_token_hash === '') {
            return false;
        }

        return hash_equals($this->access_token_hash, hash('sha256', $plainToken));
    }

    /**
     * @return array{token: string, payment: self}
     */
    public static function createForOrder(
        string $orderNumber,
        float $amount,
        CheckoutPaymentMethod $method,
    ): array {
        $token = Str::random(64);

        $payment = static::query()->create([
            'order_number' => $orderNumber,
            'amount' => $amount,
            'payment_method' => $method->slug,
            'provider' => self::PROVIDER_MANUAL,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', $token),
            'payment_details' => $method->requisiteSnapshot(),
        ]);

        return [
            'token' => $token,
            'payment' => $payment,
        ];
    }

    /**
     * @param  array<string, mixed>  $fx
     * @param  array<string, mixed>  $charge
     */
    public static function createFlowPayPending(
        string $orderNumber,
        float $amountRub,
        CheckoutPaymentMethod $method,
        array $fx,
        array $charge,
    ): self {
        $expiresAt = null;

        if (! empty($charge['expires_at'])) {
            try {
                $expiresAt = \Illuminate\Support\Carbon::parse($charge['expires_at']);
            } catch (\Throwable) {
                $expiresAt = null;
            }
        }

        return static::query()->create([
            'order_number' => $orderNumber,
            'amount' => $amountRub,
            'payment_method' => $method->slug,
            'provider' => self::PROVIDER_FLOWPAY,
            'external_id' => (string) $charge['id'],
            'hosted_url' => (string) $charge['hosted_url'],
            'charge_amount' => (float) ($charge['amount'] ?? $fx['usd']),
            'charge_currency' => (string) ($charge['currency'] ?? 'USD'),
            'fx_rate' => $fx['rate'],
            'fx_source' => $fx['source'],
            'fx_fetched_at' => $fx['fetched_at'],
            'expires_at' => $expiresAt,
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', Str::random(64)),
            'payment_details' => [
                'method_name' => $method->name,
                'provider' => self::PROVIDER_FLOWPAY,
                'flowpay_mode' => $charge['mode'] ?? 'hosted',
                'amount_rub' => $amountRub,
                'amount_usd' => (float) ($charge['amount'] ?? $fx['usd'] ?? null),
                'fx_base_rate' => $fx['base_rate'] ?? $fx['rate'],
                'fx_markup_percent' => $fx['markup_percent'] ?? 0,
                'fx_effective_rate' => $fx['rate'],
                'fx_mode' => $fx['mode'] ?? null,
            ],
        ]);
    }

    /**
     * Persist a manual crypto invoice with rates and wallet snapshot already calculated.
     *
     * @param  array{
     *     pay_currency: string,
     *     pay_amount: string,
     *     base_pay_amount?: string,
     *     amount_usd: float,
     *     fx_rate: float,
     *     fx_base_rate: float,
     *     fx_markup_percent: float,
     *     fx_source: string,
     *     fx_fetched_at: \Illuminate\Support\Carbon|string,
     *     fx_mode?: string|null,
     *     btc_usd_rate?: float|null,
     *     network: string,
     *     wallet_address: string,
     *     asset: string
     * }  $invoice
     * @return array{token: string, payment: self}
     */
    public static function createManualCryptoPending(
        string $orderNumber,
        float $amountRub,
        CheckoutPaymentMethod $method,
        array $invoice,
    ): array {
        $token = Str::random(64);

        $payment = static::query()->create([
            'order_number' => $orderNumber,
            'amount' => $amountRub,
            'payment_method' => $method->slug,
            'provider' => self::PROVIDER_MANUAL_CRYPTO,
            'charge_amount' => (float) $invoice['amount_usd'],
            'charge_currency' => 'USD',
            'fx_rate' => $invoice['fx_rate'],
            'fx_source' => $invoice['fx_source'],
            'fx_fetched_at' => $invoice['fx_fetched_at'],
            'pay_currency' => $invoice['pay_currency'],
            'pay_amount' => $invoice['pay_amount'],
            'expires_at' => $invoice['expires_at'] ?? now()->addMinutes(60),
            'status' => OrderPaymentStatus::PENDING,
            'access_token_hash' => hash('sha256', $token),
            'payment_details' => [
                'method_name' => $method->name,
                'provider' => self::PROVIDER_MANUAL_CRYPTO,
                'asset' => $invoice['asset'],
                'network' => $invoice['network'],
                'wallet_address' => $invoice['wallet_address'],
                'amount_rub' => $amountRub,
                'amount_usd' => (float) $invoice['amount_usd'],
                'pay_currency' => $invoice['pay_currency'],
                'base_pay_amount' => $invoice['base_pay_amount'] ?? $invoice['pay_amount'],
                'pay_amount' => $invoice['pay_amount'],
                'fx_base_rate' => $invoice['fx_base_rate'],
                'fx_markup_percent' => $invoice['fx_markup_percent'],
                'fx_effective_rate' => $invoice['fx_rate'],
                'fx_source' => $invoice['fx_source'],
                'fx_mode' => $invoice['fx_mode'] ?? null,
                'btc_usd_rate' => $invoice['btc_usd_rate'] ?? null,
            ],
        ]);

        return [
            'token' => $token,
            'payment' => $payment,
        ];
    }

    /**
     * Filled requisites only, for UI.
     *
     * @return array<string, string>
     */
    public function visibleRequisites(): array
    {
        $details = $this->payment_details ?? [];
        $map = [
            'recipient_name' => 'Получатель',
            'sbp_phone' => 'Телефон СБП',
            'card_number' => 'Номер карты',
            'bank_name' => 'Банк',
            'instruction' => 'Инструкция',
        ];

        $visible = [];

        foreach ($map as $key => $label) {
            $value = trim((string) ($details[$key] ?? ''));

            if ($value !== '') {
                $visible[$label] = $value;
            }
        }

        return $visible;
    }

    public function storeReceipt($uploadedFile): void
    {
        if (filled($this->receipt_path)) {
            Storage::disk('local')->delete($this->receipt_path);
        }

        $extension = strtolower($uploadedFile->getClientOriginalExtension() ?: 'bin');
        $path = $uploadedFile->storeAs(
            'order-receipts/'.$this->order_number,
            'receipt-'.now()->format('YmdHis').'.'.$extension,
            'local'
        );

        $this->forceFill([
            'receipt_path' => $path,
            'receipt_uploaded_at' => now(),
            'status' => OrderPaymentStatus::REVIEW,
            'rejection_reason' => null,
        ])->save();
    }

    public function markPaid(?User $admin = null): void
    {
        $this->forceFill([
            'status' => OrderPaymentStatus::PAID,
            'paid_at' => now(),
            'confirmed_by' => $admin?->id,
            'rejection_reason' => null,
        ])->save();
    }

    public function markRejected(string $reason): void
    {
        $this->forceFill([
            'status' => OrderPaymentStatus::REJECTED,
            'rejection_reason' => $reason,
            'paid_at' => null,
            'confirmed_by' => null,
        ])->save();
    }

    public function markUnderpaid(?string $payCurrency = null, ?string $payAmount = null): void
    {
        if ($this->status === OrderPaymentStatus::PAID) {
            return;
        }

        $this->forceFill([
            'status' => OrderPaymentStatus::UNDERPAID,
            'pay_currency' => $payCurrency ?: $this->pay_currency,
            'pay_amount' => $payAmount ?: $this->pay_amount,
            'paid_at' => null,
            'confirmed_by' => null,
        ])->save();
    }

    public function markExpired(): void
    {
        if ($this->status === OrderPaymentStatus::PAID) {
            return;
        }

        $this->forceFill([
            'status' => OrderPaymentStatus::EXPIRED,
            'paid_at' => null,
            'confirmed_by' => null,
        ])->save();
    }

    public function paymentMethodLabel(?string $paymentMethod): string
    {
        if($paymentMethod !== null){

            if($paymentMethod === 'card-sbp'){
                $paymentMethod = 'Перевод на карту СБП';
            }
            elseif($paymentMethod === self::METHOD_CRYPTO_BTC){
                $paymentMethod = 'Bitcoin (BTC)';
            }
            elseif($paymentMethod === self::METHOD_CRYPTO_USDT){
                $paymentMethod = 'USDT TRC-20';
            }
            elseif($paymentMethod === 'crypto-flowpay'){
                $paymentMethod = 'Перевод криптовалютой';
            }
            else{
                $paymentMethod = 'Новый метод оплаты?';
            }

        }
        else{
            $paymentMethod = 'Метод оплаты не определен';
        }

        return $paymentMethod;

    }


    public function receiptUploadedTelegramMessage(): string
    {
        $orderNumber = $this->order_number; //номер заказа
        $amountLabel = number_format((float) $this->amount, 2, ',', ' '); //отформатированная сумма

        $paymentMethodLabel = $this->paymentMethodLabel($this->payment_method);  //понятное название способа оплаты.
        $uploadedAt = $this->receipt_uploaded_at?->format('d.m.Y H:i'); //время загрузки чека.
        $statusLabel = $this->statusLabel();  //название статуса


        $message = "Загружен новый чек СБП \n";
        $message .= "Заказ: $orderNumber\n";
        $message .= "Сумма: $amountLabel\n";
        $message .= "Способ оплаты: $paymentMethodLabel\n";
        $message .= "Дата загрузки: $uploadedAt\n";
        $message .= "Статус: $statusLabel\n";

        return $message;
    }


    //получение абсолютного путь
    public function receiptAbsolutePath(): ?string
    {

        if(!$this->receipt_path){
            return null;
        }

        return Storage::disk('local')->path($this->receipt_path);
    }
}
