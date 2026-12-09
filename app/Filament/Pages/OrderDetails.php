<?php

namespace App\Filament\Pages;

use App\Models\OrderPayment;
use App\Services\OrderExcelService;
use App\Support\OrderPaymentStatus;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Services\OrderPaymentActionService;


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

        return OrderPayment::query()->find($this->orderPaymentId);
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

    private function syncOrderPayment(string $orderNumber): void
    {
        $payment = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->first();

        $this->orderPaymentId = $payment?->id;
    }

    public function boot(OrderPaymentActionService $service): void
    {
        // Пока ничего не добавляй
    }

}
