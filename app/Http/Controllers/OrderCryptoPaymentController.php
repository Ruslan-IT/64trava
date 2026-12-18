<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\OrderPayment;
use App\Support\CryptoPaymentQr;
use App\Support\OrderPaymentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderCryptoPaymentController extends Controller
{
    public function show(Request $request, string $orderNumber): View
    {
        $payment = $this->authorizeCryptoPayment($request, $orderNumber);
        $categories = Category::orderBy('name')->get();
        $token = (string) $request->query('token', '');
        $qrDataUri = CryptoPaymentQr::dataUri($payment);
        $qrPayload = CryptoPaymentQr::payload($payment);
        $statusPollUrl = route('order.crypto-payment.status', [
            'orderNumber' => $payment->order_number,
            'token' => $token,
        ]);

        return view('order.crypto-payment', compact(
            'payment',
            'categories',
            'token',
            'qrDataUri',
            'qrPayload',
            'statusPollUrl',
        ));
    }

    public function status(Request $request, string $orderNumber): JsonResponse
    {
        $payment = $this->authorizeCryptoPayment($request, $orderNumber);

        return response()->json([
            'status' => $payment->status,
            'status_label' => $payment->statusLabel(),
            'is_paid' => $payment->status === OrderPaymentStatus::PAID,
            'is_rejected' => $payment->status === OrderPaymentStatus::REJECTED,
            'is_expired' => $payment->status === OrderPaymentStatus::EXPIRED,
            'rejection_reason' => $payment->rejection_reason,
        ]);
    }

    private function authorizeCryptoPayment(Request $request, string $orderNumber): OrderPayment
    {
        $token = (string) ($request->input('token') ?: $request->query('token', ''));

        abort_if($token === '', 403);

        $payment = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        abort_unless($payment->isManualCrypto(), 404);
        abort_unless($payment->tokenMatches($token), 403);

        return $payment;
    }
}
