<?php

namespace App\Filament\Pages;

use App\Models\OrderPayment;
use App\Services\OrderExcelService;
use App\Services\OrderPurgeService;
use App\Support\OrderPaymentStatus;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Throwable;

class Orders extends Page
{
    protected string $view = 'filament.pages.orders';

    protected static ?string $title = 'Заказы';

    protected static ?string $navigationLabel = 'Заказы';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $slug = 'orders';

    public array $orders = [];

    /** @var array<string, array{status: string, label: string}> */
    public array $paymentStatuses = [];

    public bool $confirmingDeleteAll = false;

    public string $deleteConfirmation = '';

    public int $ordersToDelete = 0;

    public function mount(OrderExcelService $orderExcelService, OrderPurgeService $orderPurgeService): void
    {
        $this->refreshOrders($orderExcelService);
        $this->ordersToDelete = $orderPurgeService->countOrders();
    }

    public function beginDeleteAllOrders(OrderPurgeService $orderPurgeService): void
    {
        $this->authorizeOrderPurge();

        $this->ordersToDelete = $orderPurgeService->countOrders();
        $this->deleteConfirmation = '';
        $this->confirmingDeleteAll = true;
        $this->resetValidation();
    }

    public function cancelDeleteAllOrders(): void
    {
        $this->confirmingDeleteAll = false;
        $this->deleteConfirmation = '';
        $this->resetValidation();
    }

    public function deleteAllOrders(OrderPurgeService $orderPurgeService, OrderExcelService $orderExcelService): void
    {
        $this->authorizeOrderPurge();

        if (! $this->confirmingDeleteAll) {
            throw ValidationException::withMessages([
                'deleteConfirmation' => 'Сначала подтвердите необратимое удаление.',
            ]);
        }

        if (trim($this->deleteConfirmation) !== OrderPurgeService::CONFIRMATION_PHRASE) {
            throw ValidationException::withMessages([
                'deleteConfirmation' => 'Введите фразу УДАЛИТЬ ВСЕ ЗАКАЗЫ.',
            ]);
        }

        try {
            $result = $orderPurgeService->purgeAll();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Не удалось удалить заказы')
                ->body($exception->getMessage())
                ->send();

            $this->refreshOrders($orderExcelService);
            $this->ordersToDelete = $orderPurgeService->countOrders();

            return;
        }

        $this->confirmingDeleteAll = false;
        $this->deleteConfirmation = '';
        $this->refreshOrders($orderExcelService);
        $this->ordersToDelete = $orderPurgeService->countOrders();

        Notification::make()
            ->success()
            ->title('Все заказы удалены')
            ->body('Удалено заказов: '.$result['orders'].'.')
            ->send();
    }

    public function show(
        string $number,
        OrderExcelService $orderExcelService
    ) {
        $order = $orderExcelService->find($number);

        abort_if(! $order, 404);

        return view('filament.pages.order-show', compact('order'));
    }

    private function authorizeOrderPurge(): void
    {
        abort_unless(auth()->check() && auth()->user() !== null, 403);
    }

    private function refreshOrders(OrderExcelService $orderExcelService): void
    {
        $this->orders = $orderExcelService->all();
        $this->paymentStatuses = [];

        $numbers = collect($this->orders)
            ->pluck('number')
            ->filter()
            ->values()
            ->all();

        if ($numbers === []) {
            return;
        }

        $this->paymentStatuses = OrderPayment::query()
            ->whereIn('order_number', $numbers)
            ->get(['order_number', 'status', 'payment_method', 'provider'])
            ->mapWithKeys(fn (OrderPayment $payment) => [
                $payment->order_number => [
                    'status' => $payment->status,
                    'label' => OrderPaymentStatus::label($payment->status),
                    'method' => $payment->isFlowPay()
                        ? 'FlowPay'
                        : ($payment->isManualCrypto() ? 'Крипта' : 'СБП'),
                ],
            ])
            ->all();
    }
}
