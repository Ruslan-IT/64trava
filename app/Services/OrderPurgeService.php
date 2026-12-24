<?php

namespace App\Services;

use App\Models\CryptoAmlCheck;
use App\Models\CryptoIncomingTransaction;
use App\Models\OrderMailDispatch;
use App\Models\OrderPayment;
use App\Models\PromoCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class OrderPurgeService
{
    public const CONFIRMATION_PHRASE = 'УДАЛИТЬ ВСЕ ЗАКАЗЫ';

    public function __construct(
        private OrderExcelService $orderExcelService,
    ) {
    }

    public function countOrders(): int
    {
        return count($this->collectOrderNumbers());
    }

    /**
     * @return array{orders: int, payments: int, files_failed: int}
     */
    public function purgeAll(): array
    {
        $plan = $this->buildPlan();

        DB::transaction(function () use ($plan): void {
            if ($plan['transaction_ids'] !== []) {
                CryptoAmlCheck::query()
                    ->whereIn('crypto_incoming_transaction_id', $plan['transaction_ids'])
                    ->delete();

                CryptoIncomingTransaction::query()
                    ->whereIn('id', $plan['transaction_ids'])
                    ->delete();
            }

            if ($plan['payment_ids'] !== []) {
                OrderPayment::query()
                    ->whereIn('id', $plan['payment_ids'])
                    ->delete();
            }

            if ($plan['order_numbers'] !== []) {
                OrderMailDispatch::query()
                    ->whereIn('order_number', $plan['order_numbers'])
                    ->delete();
            }

            if ($plan['promo_ids_to_delete'] !== []) {
                PromoCode::query()
                    ->whereIn('id', $plan['promo_ids_to_delete'])
                    ->delete();
            }

            if ($plan['promo_ids_to_unlink'] !== []) {
                PromoCode::query()
                    ->whereIn('id', $plan['promo_ids_to_unlink'])
                    ->update(['order_number' => null]);
            }
        });

        $filesFailed = $this->deleteCollectedFiles($plan);

        if ($filesFailed > 0) {
            throw new RuntimeException('Заказы удалены из базы, но часть файлов заказов удалить не удалось.');
        }

        return [
            'orders' => count($plan['order_numbers']),
            'payments' => count($plan['payment_ids']),
            'files_failed' => $filesFailed,
        ];
    }

    /**
     * @return list<string>
     */
    private function collectOrderNumbers(): array
    {
        $numbers = [];

        foreach ($this->orderExcelService->all() as $order) {
            $number = trim((string) ($order['number'] ?? ''));

            if ($number !== '') {
                $numbers[] = $number;
            }
        }

        foreach (glob($this->orderExcelService->directory().'/*.xlsx') ?: [] as $file) {
            if (preg_match('/^(ORD-[0-9]{8}-[0-9]{6}-[0-9]{3})_/', basename($file), $matches) === 1) {
                $numbers[] = $matches[1];
            }
        }

        $numbers = array_merge(
            $numbers,
            OrderPayment::query()->pluck('order_number')->all(),
            OrderMailDispatch::query()->pluck('order_number')->all(),
        );

        $numbers = array_values(array_unique(array_filter(
            array_map(static fn ($number): string => trim((string) $number), $numbers),
            static fn (string $number): bool => $number !== '',
        )));

        sort($numbers);

        return $numbers;
    }

    /**
     * @return array{
     *     order_numbers: list<string>,
     *     payment_ids: list<int>,
     *     transaction_ids: list<int>,
     *     promo_ids_to_delete: list<int>,
     *     promo_ids_to_unlink: list<int>,
     *     excel_files: list<string>,
     *     receipt_paths: list<string>,
     *     receipt_directories: list<string>,
     *     image_directories: list<string>
     * }
     */
    private function buildPlan(): array
    {
        $orderNumbers = $this->collectOrderNumbers();
        $excelOrders = $this->orderExcelService->all();

        $payments = $orderNumbers === []
            ? collect()
            : OrderPayment::query()->whereIn('order_number', $orderNumbers)->get(['id', 'order_number', 'receipt_path']);

        $paymentIds = $payments->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $transactionIds = $paymentIds === []
            ? []
            : CryptoIncomingTransaction::query()
                ->whereIn('order_payment_id', $paymentIds)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

        [$promoIdsToDelete, $promoIdsToUnlink] = $this->promoIdsForOrders($orderNumbers, $excelOrders);

        $excelFiles = [];

        foreach ($excelOrders as $order) {
            $file = trim((string) ($order['file'] ?? ''));

            if ($file !== '') {
                $excelFiles[] = $this->orderExcelService->directory().DIRECTORY_SEPARATOR.$file;
            }
        }

        foreach ($orderNumbers as $number) {
            foreach (glob($this->orderExcelService->directory().'/'.$number.'_*.xlsx') ?: [] as $file) {
                $excelFiles[] = $file;
            }
        }

        $receiptPaths = [];
        $receiptDirectories = [];

        foreach ($payments as $payment) {
            if (filled($payment->receipt_path)) {
                $receiptPaths[] = (string) $payment->receipt_path;
            }

            $receiptDirectories[] = 'order-receipts/'.$payment->order_number;
        }

        $imageDirectories = [];

        foreach ($orderNumbers as $number) {
            $imageDirectories[] = 'order-images/'.$number;
        }

        return [
            'order_numbers' => $orderNumbers,
            'payment_ids' => $paymentIds,
            'transaction_ids' => $transactionIds,
            'promo_ids_to_delete' => $promoIdsToDelete,
            'promo_ids_to_unlink' => $promoIdsToUnlink,
            'excel_files' => array_values(array_unique($excelFiles)),
            'receipt_paths' => array_values(array_unique($receiptPaths)),
            'receipt_directories' => array_values(array_unique($receiptDirectories)),
            'image_directories' => array_values(array_unique($imageDirectories)),
        ];
    }

    /**
     * @param  list<string>  $orderNumbers
     * @param  list<array<string, mixed>>  $excelOrders
     * @return array{0: list<int>, 1: list<int>}
     */
    private function promoIdsForOrders(array $orderNumbers, array $excelOrders): array
    {
        if ($orderNumbers === []) {
            return [[], []];
        }

        $codesByOrder = [];

        foreach ($excelOrders as $order) {
            $number = trim((string) ($order['number'] ?? ''));
            $code = strtoupper(trim((string) ($order['promo_code'] ?? '')));

            if ($number === '' || $code === '') {
                continue;
            }

            $codesByOrder[$number][] = $code;
        }

        $delete = [];
        $unlink = [];

        $promos = PromoCode::query()
            ->whereIn('order_number', $orderNumbers)
            ->get(['id', 'code', 'status', 'order_number']);

        foreach ($promos as $promo) {
            $code = strtoupper(trim((string) $promo->code));
            $issuedFor = (string) $promo->order_number;
            $usedInOtherOrder = false;

            foreach ($codesByOrder as $orderNumber => $codes) {
                if ($orderNumber !== $issuedFor && in_array($code, $codes, true)) {
                    $usedInOtherOrder = true;
                    break;
                }
            }

            if ($usedInOtherOrder || $promo->status === 'used') {
                $unlink[] = (int) $promo->id;

                continue;
            }

            $delete[] = (int) $promo->id;
        }

        return [$delete, $unlink];
    }

    /**
     * @param  array{
     *     excel_files: list<string>,
     *     receipt_paths: list<string>,
     *     receipt_directories: list<string>,
     *     image_directories: list<string>
     * }  $plan
     */
    private function deleteCollectedFiles(array $plan): int
    {
        $failed = 0;

        foreach ($plan['excel_files'] as $file) {
            if (! is_file($file)) {
                continue;
            }

            if (! @unlink($file)) {
                $failed++;
                Log::error('Order excel file delete failed', ['file' => $file]);
            }
        }

        $local = Storage::disk('local');

        foreach ($plan['receipt_paths'] as $path) {
            if (! $local->exists($path)) {
                continue;
            }

            $stillUsed = OrderPayment::query()->where('receipt_path', $path)->exists();

            if ($stillUsed) {
                continue;
            }

            if (! $local->delete($path)) {
                $failed++;
                Log::error('Order receipt file delete failed', ['path' => $path]);
            }
        }

        foreach ($plan['receipt_directories'] as $directory) {
            if (! $local->exists($directory)) {
                continue;
            }

            $orderNumber = basename($directory);
            $stillUsed = OrderPayment::query()->where('order_number', $orderNumber)->exists();

            if ($stillUsed) {
                continue;
            }

            if (! $local->deleteDirectory($directory)) {
                $failed++;
                Log::error('Order receipt directory delete failed', ['directory' => $directory]);
            }
        }

        $public = Storage::disk('public');

        foreach ($plan['image_directories'] as $directory) {
            if (! $public->exists($directory)) {
                continue;
            }

            if (! $public->deleteDirectory($directory)) {
                $failed++;
                Log::error('Order image directory delete failed', ['directory' => $directory]);
            }
        }

        return $failed;
    }
}
