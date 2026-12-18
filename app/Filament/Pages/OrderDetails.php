<?php

namespace App\Filament\Pages;

use App\Filament\Resources\CryptoIncomingTransactions\CryptoIncomingTransactionResource;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderPayment;
use App\Services\CryptoAmlCheckService;
use App\Services\CryptoIncomingManualMatchService;
use App\Services\OrderExcelService;
use App\Services\OrderPaymentActionService;
use App\Support\CryptoAmlStatus;
use App\Support\GetBlockAmlError;
use App\Support\OrderPaymentStatus;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderDetails extends Page
{
    protected string $view = 'filament.pages.order-details';

    protected static ?string $title = 'Заказ';

    protected static ?string $slug = 'orders/{number}';

    protected static bool $shouldRegisterNavigation = false;

    public array $order = [];

    public ?int $orderPaymentId = null;

    public string $rejectionReason = '';

    public function mount(
        string $number,
        OrderExcelService $orderExcelService
    ): void {
        $order = $orderExcelService->find($number);

        abort_if(! $order, 404);

        $this->order = $order;
        $this->syncOrderPayment($number);
    }

    public function getOrderPaymentProperty(): ?OrderPayment
    {
        if (! $this->orderPaymentId) {
            return null;
        }

        return OrderPayment::query()
            ->with([
                'cryptoIncomingTransactions.latestAmlCheck',
                'cryptoIncomingTransactions.amlChecks',
            ])
            ->find($this->orderPaymentId);
    }

    public function getCryptoIncomingProperty(): ?CryptoIncomingTransaction
    {
        return $this->orderPayment?->primaryCryptoIncoming();
    }

    /**
     * Unassigned incoming TX that can be resolved manually for this invoice.
     *
     * @return \Illuminate\Support\Collection<int, CryptoIncomingTransaction>
     */
    public function getUnresolvedCryptoIncomingProperty()
    {
        $payment = $this->orderPayment;
        if (! $payment || ! $payment->isManualCrypto() || $payment->primaryCryptoIncoming()?->isAssigned()) {
            return collect();
        }

        $address = trim((string) data_get($payment->payment_details, 'wallet_address', ''));
        $asset = strtoupper((string) $payment->pay_currency) === 'BTC' ? 'btc' : 'usdt';

        if ($address === '') {
            return collect();
        }

        $matcher = app(CryptoIncomingManualMatchService::class);

        return CryptoIncomingTransaction::query()
            ->whereNull('order_payment_id')
            ->whereIn('match_status', [
                CryptoIncomingTransaction::MATCH_UNMATCHED,
                CryptoIncomingTransaction::MATCH_AMBIGUOUS,
            ])
            ->where('asset', $asset)
            ->where('to_address', $address)
            ->orderByDesc('id')
            ->get()
            ->filter(fn (CryptoIncomingTransaction $tx): bool => $tx->needsManualResolution()
                && $matcher->candidates($tx)->contains('id', $payment->id))
            ->values();
    }

    public function cryptoIncomingViewUrl(CryptoIncomingTransaction $tx): string
    {
        return CryptoIncomingTransactionResource::getUrl('view', ['record' => $tx]);
    }

    public function confirmPayment(OrderPaymentActionService $service): void
    {
        $payment = $this->orderPayment;
        abort_unless($payment, 404);

        $admin = auth()->user();
        abort_unless($admin !== null, 403);

        $service->confirm($payment, $admin);
        $this->syncOrderPayment($payment->order_number);

        Notification::make()
            ->success()
            ->title('Оплата подтверждена')
            ->send();
    }

    public function rejectPayment(OrderPaymentActionService $service): void
    {
        $payment = $this->orderPayment;
        abort_unless($payment, 404);

        $this->validate([
            'rejectionReason' => ['required', 'string', 'max:1000'],
        ], [
            'rejectionReason.required' => 'Укажите причину отклонения.',
        ]);

        $service->reject($payment, $this->rejectionReason);
        $this->rejectionReason = '';
        $this->syncOrderPayment($payment->order_number);

        Notification::make()
            ->success()
            ->title('Оплата отклонена')
            ->send();
    }

    /**
     * Explicit paid GetBlock AML run for the matched incoming TX.
     */
    public function runCryptoAmlCheck(CryptoAmlCheckService $aml, bool $force = false): void
    {
        $payment = $this->orderPayment;
        abort_unless($payment && $payment->isManualCrypto(), 404);

        $incoming = $payment->primaryCryptoIncoming();
        abort_unless($incoming && $incoming->isAssigned(), 404);

        $result = $aml->checkIncoming($incoming, $force);
        $this->syncOrderPayment($payment->order_number);

        if ($result['skipped']) {
            Notification::make()
                ->warning()
                ->title('AML не запущена')
                ->body($result['message'] ?? 'Проверка пропущена (уже выполнена или занята).')
                ->send();

            return;
        }

        $body = CryptoAmlStatus::label($result['status']);
        if (! empty($result['manager_message'])) {
            $body .= "\n".$result['manager_message'];
        } elseif (! empty($result['message']) && $result['status'] === CryptoAmlStatus::ERROR) {
            $body .= "\n".$result['message'];
        }

        $notification = Notification::make()
            ->title($result['billed'] ? 'AML выполнена (платный запрос)' : 'AML завершена без списания')
            ->body($body);

        if ($result['status'] === CryptoAmlStatus::CLEAN) {
            $notification->success();
        } elseif (($result['error_code'] ?? null) === GetBlockAmlError::INSUFFICIENT_BALANCE) {
            $notification->danger();
        } else {
            $notification->warning();
        }

        $notification->send();
    }

    public function refreshGetBlockAmlUsage(CryptoAmlCheckService $aml): void
    {
        $ping = $aml->pingConnection();
        $meta = $aml->usageSnapshot(forceRefresh: false);

        $notification = Notification::make()
            ->title($ping['ok'] ? 'GetBlock.net AML: OK' : 'GetBlock.net AML: ошибка')
            ->body($ping['label']."\n".$meta['label']);

        if ($ping['ok']) {
            $notification->success();
        } else {
            $notification->warning();
        }

        $notification->send();
    }

    /**
     * Mark stuck CHECKING as UNKNOWN without a new GetBlock HTTP call.
     */
    public function abandonCryptoAmlChecking(CryptoAmlCheckService $aml): void
    {
        $payment = $this->orderPayment;
        abort_unless($payment && $payment->isManualCrypto(), 404);

        $incoming = $payment->primaryCryptoIncoming();
        abort_unless($incoming && $incoming->isAssigned(), 404);

        $result = $aml->abandonUnresolvedChecking($incoming);
        $this->syncOrderPayment($payment->order_number);

        Notification::make()
            ->warning()
            ->title('AML: '.CryptoAmlStatus::label($result['status']))
            ->body($result['message'] ?? '')
            ->send();
    }

    public function downloadReceipt(): StreamedResponse
    {
        $payment = $this->orderPayment;

        abort_unless(
            $payment
            && filled($payment->receipt_path)
            && Storage::disk('local')->exists($payment->receipt_path),
            404
        );

        return Storage::disk('local')->download($payment->receipt_path);
    }

    public function paymentStatusLabel(): string
    {
        $payment = $this->orderPayment;

        if (! $payment) {
            return '';
        }

        return OrderPaymentStatus::label($payment->status);
    }

    public function cryptoConfirmConfirmText(): string
    {
        $warning = $this->orderPayment?->cryptoConfirmWarning();

        if ($warning) {
            return $warning.' Подтвердить поступление оплаты?';
        }

        return 'Подтвердить поступление оплаты по этому заказу?';
    }

    private function syncOrderPayment(string $orderNumber): void
    {
        $payment = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->first();

        $this->orderPaymentId = $payment?->id;
    }
}
