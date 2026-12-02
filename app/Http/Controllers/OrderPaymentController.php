<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\OrderPayment;
use App\Support\OrderPaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderPaymentController extends Controller
{
    public function show(Request $request, string $orderNumber)
    {
        $payment = $this->authorizePayment($request, $orderNumber);
        $categories = Category::orderBy('name')->get();
        $token = (string) $request->query('token', '');

        return view('order.payment', compact('payment', 'categories', 'token'));
    }

    public function upload(Request $request, string $orderNumber)
    {
        $payment = $this->authorizePayment($request, $orderNumber);

        if ($payment->status === OrderPaymentStatus::PAID) {
            return redirect()
                ->route('order.payment', [
                    'orderNumber' => $payment->order_number,
                    'token' => (string) $request->input('token', $request->query('token')),
                ])
                ->with('payment_status', 'Этот заказ уже оплачен.');
        }

        if (! $payment->allowsReceiptUpload()) {
            return redirect()
                ->route('order.payment', [
                    'orderNumber' => $payment->order_number,
                    'token' => (string) $request->input('token', $request->query('token')),
                ])
                ->withErrors([
                    'receipt' => 'Сейчас нельзя загрузить чек. Дождитесь проверки администратором.',
                ]);
        }

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'receipt' => [
                'required',
                'file',
                'max:5120',
                'mimetypes:image/jpeg,image/png,application/pdf',
            ],
        ], [
            'receipt.required' => 'Прикрепите файл чека.',
            'receipt.max' => 'Размер файла не должен превышать 5 МБ.',
            'receipt.mimetypes' => 'Допустимы только JPG, JPEG, PNG или PDF.',
        ]);

        if (! $payment->tokenMatches($validated['token'])) {
            throw ValidationException::withMessages([
                'token' => 'Недействительная ссылка оплаты.',
            ]);
        }

        $payment->storeReceipt($request->file('receipt'));

        return redirect()
            ->route('order.payment', [
                'orderNumber' => $payment->order_number,
                'token' => $validated['token'],
            ])
            ->with('payment_status', 'Чек отправлен. Ожидайте проверки оплаты администратором.');
    }

    private function authorizePayment(Request $request, string $orderNumber): OrderPayment
    {
        $token = (string) ($request->input('token') ?: $request->query('token', ''));

        abort_if($token === '', 403);

        $payment = OrderPayment::query()
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        abort_unless($payment->tokenMatches($token), 403);

        return $payment;
    }
}
