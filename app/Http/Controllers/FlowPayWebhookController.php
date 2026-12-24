<?php

namespace App\Http\Controllers;

use App\Models\OrderPayment;
use App\Services\FlowPayClient;
use App\Services\FlowPaySettingsService;
use App\Services\PromoCodeService;
use App\Support\OrderPaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class FlowPayWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        FlowPayClient $flowPayClient,
        FlowPaySettingsService $settings,
    ): Response {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('X-Webhook-Signature', '');

        if (! $settings->hasWebhookSecret()) {
            return response('webhook not configured', 400);
        }

        try {
            $secret = $settings->webhookSecret();
        } catch (\Throwable) {
            return response('webhook not configured', 400);
        }

        if ($secret === '' || ! $this->signatureIsValid($rawBody, $signature, $secret)) {
            return response('bad signature', 400);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            return response('invalid payload', 400);
        }

        $event = (string) ($payload['event'] ?? '');
        $chargeId = (string) ($payload['charge_id'] ?? $payload['id'] ?? '');
        $orderId = (string) ($payload['order_id'] ?? '');

        if ($chargeId === '' || $orderId === '') {
            return response('missing identifiers', 400);
        }

        $payment = OrderPayment::query()
            ->where('provider', OrderPayment::PROVIDER_FLOWPAY)
            ->where('external_id', $chargeId)
            ->where('order_number', $orderId)
            ->first();

        if (! $payment) {
            Log::warning('FlowPay webhook for unknown payment', [
                'charge_id' => $chargeId,
                'order_id' => $orderId,
                'event' => $event,
            ]);

            return response('ok', 200);
        }

        $payCurrency = isset($payload['pay_currency']) ? (string) $payload['pay_currency'] : null;
        $payAmount = isset($payload['pay_amount']) ? (string) $payload['pay_amount'] : null;

        if ($payCurrency) {
            $payment->pay_currency = $payCurrency;
        }

        if ($payAmount) {
            $payment->pay_amount = $payAmount;
        }

        match ($event) {
            'invoice.paid' => $this->handlePaid($payment, $flowPayClient, $chargeId),
            'invoice.underpaid' => $payment->markUnderpaid($payCurrency, $payAmount),
            'invoice.expired' => $payment->markExpired(),
            default => Log::info('FlowPay webhook ignored event', [
                'event' => $event,
                'charge_id' => $chargeId,
            ]),
        };

        return response('ok', 200);
    }

    private function handlePaid(OrderPayment $payment, FlowPayClient $flowPayClient, string $chargeId): void
    {
        if ($payment->status === OrderPaymentStatus::PAID) {
            app(PromoCodeService::class)->activateForPaidOrder($payment->order_number);

            return;
        }

        try {
            $charge = $flowPayClient->getCharge($chargeId);
            $remoteStatus = (string) ($charge['status'] ?? '');

            if (! in_array($remoteStatus, ['paid', 'overpaid'], true)) {
                Log::warning('FlowPay webhook paid but API status is not paid', [
                    'charge_id' => $chargeId,
                    'api_status' => $remoteStatus,
                ]);

                return;
            }

            if (! empty($charge['pay_currency'])) {
                $payment->pay_currency = (string) $charge['pay_currency'];
            }

            if (! empty($charge['pay_amount'])) {
                $payment->pay_amount = (string) $charge['pay_amount'];
            }
        } catch (\Throwable $e) {
            Log::error('FlowPay webhook paid verification failed', [
                'charge_id' => $chargeId,
                'message' => $e->getMessage(),
            ]);

            // Still trust signed webhook for paid after signature verification,
            // but keep API check as preferred path when available.
        }

        $payment->markPaid();

        app(PromoCodeService::class)->activateForPaidOrder($payment->order_number);
    }

    private function signatureIsValid(string $rawBody, string $signature, string $secret): bool
    {
        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }
}
