<?php

namespace App\Filament\Pages;

use App\Models\OrderPayment;
use App\Services\OrderExcelService;
use App\Support\OrderPaymentStatus;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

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

    public function mount(OrderExcelService $orderExcelService): void
    {
        $this->orders = $orderExcelService->all();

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

    public function show(
        string $number,
        OrderExcelService $orderExcelService
    ) {
        $order = $orderExcelService->find($number);

        abort_if(! $order, 404);

        return view('filament.pages.order-show', compact('order'));
    }
}
