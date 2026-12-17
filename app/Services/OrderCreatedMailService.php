<?php

namespace App\Services;

use App\Mail\OrderCreatedCustomerMail;
use App\Mail\OrderCreatedManagerMail;
use App\Models\CheckoutPaymentMethod;
use App\Models\OrderMailDispatch;
use App\Models\OrderNotificationSetting;
use App\Models\OrderPayment;
use App\Support\OrderPaymentInstructionBuilder;
use App\Support\OrderPaymentStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OrderCreatedMailService
{
    /**
     * @param  array<string, mixed>  $orderData
     */
    public function sendForCreatedOrder(
        array $orderData,
        ?OrderPayment $payment,
        ?string $paymentAccessToken,
        ?string $flowPayHostedUrl,
        bool $manualCryptoRedirect,
        ?CheckoutPaymentMethod $paymentMethod = null,
    ): void {
        $payload = $this->buildPayload(
            $orderData,
            $payment,
            $paymentAccessToken,
            $flowPayHostedUrl,
            $manualCryptoRedirect,
            $paymentMethod,
        );

        $customerEmail = trim((string) ($orderData['email'] ?? ''));
        if ($customerEmail !== '') {
            $this->dispatch(
                orderNumber: (string) $orderData['number'],
                recipientType: OrderMailDispatch::TYPE_CUSTOMER,
                recipientEmail: $customerEmail,
                send: fn () => Mail::to($customerEmail)->send(new OrderCreatedCustomerMail($payload)),
            );
        } else {
            Log::error('Order created mail skipped: empty customer email', [
                'order' => $orderData['number'] ?? null,
                'type' => OrderMailDispatch::TYPE_CUSTOMER,
            ]);
        }

        $managerEmail = OrderNotificationSetting::current()->managerEmail();
        if ($managerEmail !== null) {
            $managerPayload = $payload;
            $managerPayload['admin_url'] = url('/admin/orders/'.$orderData['number']);

            $this->dispatch(
                orderNumber: (string) $orderData['number'],
                recipientType: OrderMailDispatch::TYPE_MANAGER,
                recipientEmail: $managerEmail,
                send: fn () => Mail::to($managerEmail)->send(new OrderCreatedManagerMail($managerPayload)),
            );
        }
    }

    /**
     * @param  callable(): void  $send
     */
    private function dispatch(
        string $orderNumber,
        string $recipientType,
        string $recipientEmail,
        callable $send,
    ): void {
        try {
            $dispatch = OrderMailDispatch::query()->create([
                'order_number' => $orderNumber,
                'recipient_type' => $recipientType,
                'recipient_email' => $recipientEmail,
                'status' => OrderMailDispatch::STATUS_PENDING,
                'error_message' => null,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $dispatch = OrderMailDispatch::query()
                ->where('order_number', $orderNumber)
                ->where('recipient_type', $recipientType)
                ->first();

            if (! $dispatch || $dispatch->status === OrderMailDispatch::STATUS_SENT) {
                Log::info('Order created mail skipped: already dispatched', [
                    'order' => $orderNumber,
                    'type' => $recipientType,
                    'recipient' => $recipientEmail,
                    'result' => 'duplicate',
                ]);

                return;
            }

            $dispatch->recipient_email = $recipientEmail;
        }

        try {
            $send();

            $dispatch->forceFill([
                'status' => OrderMailDispatch::STATUS_SENT,
                'error_message' => null,
            ])->save();

            Log::info('Order created mail sent', [
                'order' => $orderNumber,
                'type' => $recipientType,
                'recipient' => $recipientEmail,
                'result' => 'sent',
            ]);
        } catch (Throwable $exception) {
            $dispatch->forceFill([
                'status' => OrderMailDispatch::STATUS_FAILED,
                'error_message' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            Log::error('Order created mail failed', [
                'order' => $orderNumber,
                'type' => $recipientType,
                'recipient' => $recipientEmail,
                'result' => 'failed',
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        $code = (string) ($exception->errorInfo[1] ?? $exception->getCode());

        return in_array($code, ['1062', '23000', '23505'], true)
            || str_contains(mb_strtolower($exception->getMessage()), 'unique')
            || str_contains(mb_strtolower($exception->getMessage()), 'duplicate');
    }

    /**
     * @param  array<string, mixed>  $orderData
     * @return array<string, mixed>
     */
    private function buildPayload(
        array $orderData,
        ?OrderPayment $payment,
        ?string $paymentAccessToken,
        ?string $flowPayHostedUrl,
        bool $manualCryptoRedirect,
        ?CheckoutPaymentMethod $paymentMethod,
    ): array {
        $slug = (string) ($orderData['payment_slug'] ?? $payment?->payment_method ?? '');
        $name = (string) ($orderData['payment_method'] ?? $paymentMethod?->name ?? $slug);

        $instructions = OrderPaymentInstructionBuilder::build(
            paymentMethodSlug: $slug,
            paymentMethodName: $name,
            payment: $payment,
            paymentAccessToken: $paymentAccessToken,
            flowPayHostedUrl: $flowPayHostedUrl,
            manualCryptoRedirect: $manualCryptoRedirect,
            paymentMethodModel: $paymentMethod,
        );

        return [
            'order_number' => (string) ($orderData['number'] ?? ''),
            'created_at' => (string) ($orderData['created_at'] ?? ''),
            'customer_name' => (string) ($orderData['name'] ?? ''),
            'customer_email' => (string) ($orderData['email'] ?? ''),
            'customer_phone' => (string) ($orderData['phone'] ?? ''),
            'country' => (string) ($orderData['country'] ?? ''),
            'region' => (string) ($orderData['region'] ?? ''),
            'city' => (string) ($orderData['city'] ?? ''),
            'city_name' => (string) ($orderData['city_name'] ?? ''),
            'address' => (string) ($orderData['address'] ?? ''),
            'comment' => (string) ($orderData['comment'] ?? ''),
            'delivery_method' => (string) ($orderData['delivery_method'] ?? ''),
            'items' => array_values($orderData['items'] ?? []),
            'bonuses' => array_values($orderData['bonuses'] ?? []),
            'subtotal' => (float) ($orderData['subtotal'] ?? 0),
            'discount' => (float) ($orderData['discount'] ?? 0),
            'delivery' => (float) ($orderData['delivery'] ?? 0),
            'total' => (float) ($orderData['total'] ?? 0),
            'promo_code' => (string) ($orderData['promo_code'] ?? ''),
            'extra_fields' => array_values($orderData['extra_fields'] ?? []),
            'payment' => $instructions,
            'payment_status_label' => $instructions['payment_status_label']
                ?? OrderPaymentStatus::label(OrderPaymentStatus::PENDING),
            'admin_url' => null,
        ];
    }
}
