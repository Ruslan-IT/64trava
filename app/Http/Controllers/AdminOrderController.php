<?php

namespace App\Http\Controllers;

use App\Models\OrderPayment;
use App\Services\OrderExcelService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminOrderController extends Controller
{
    public function show(string $number, OrderExcelService $orderExcelService) {
        $order = $orderExcelService->find($number);

        abort_if(!$order, 404);

        return view('filament.pages.order-show', compact('order'));
    }

    public function download(
        string $number,
        OrderExcelService $orderExcelService
    ): BinaryFileResponse {
        $file = $orderExcelService->getFilePath($number);

        abort_if(!$file, 404);

        return response()->download($file);
    }

    public function receipt(string $number): StreamedResponse
    {
        abort_unless(auth()->check(), 403);

        $payment = OrderPayment::query()
            ->where('order_number', $number)
            ->firstOrFail();

        abort_unless(
            filled($payment->receipt_path)
            && Storage::disk('local')->exists($payment->receipt_path),
            404
        );

        return Storage::disk('local')->response($payment->receipt_path);
    }
}
