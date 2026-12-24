<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class OrderExcelService
{
    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?: storage_path('app/orders');
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function save(array $order): string
    {
        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }

        $spreadsheet = new Spreadsheet();

        $ordersSheet = $spreadsheet->getActiveSheet();
        $ordersSheet->setTitle('Заказ');

        $itemsSheet = $spreadsheet->createSheet();
        $itemsSheet->setTitle('Товары');

        $bonusesSheet = $spreadsheet->createSheet();
        $bonusesSheet->setTitle('Бонусы');

        $this->createOrderSheet($ordersSheet, $order);
        $this->createItemsSheet($itemsSheet, $order);
        $this->createBonusesSheet($bonusesSheet, $order);

        $date = now()->format('d.m.Y');

        $fileName = $order['number'].'_'.$date.'.xlsx';

        $filePath = $this->directory.'/'.$fileName;

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return $fileName;
    }

    private function createOrderSheet($sheet, array $order): void
    {
        $rows = [
            ['Номер заказа', $order['number']],
            ['Дата', $order['created_at']],
            ['Имя', $order['name']],
            ['Телефон', $order['phone']],
            ['Email', $order['email']],
            ['Город', $order['city']],
            ['Адрес', $order['address']],
            ['Комментарий', $order['comment']],
            ['Способ оплаты', $order['payment_method']],
            ['Промокод', $order['promo_code']],
            ['Сумма товаров', $order['subtotal']],
            ['Скидка', $order['discount']],
            ['Доставка', $order['delivery']],
            ['Итого', $order['total']],
            ['Способ доставки', $order['delivery_method'] ?? ''],
        ];

        foreach ($order['extra_fields'] ?? [] as $extraField) {
            if (! is_array($extraField) || count($extraField) < 2) {
                continue;
            }

            $rows[] = [(string) $extraField[0], (string) $extraField[1]];
        }

        $sheet->fromArray($rows, null, 'A1');

        $lastRow = count($rows);

        $sheet->getStyle('A1:A'.$lastRow)->getFont()->setBold(true);

        $sheet->getStyle('B11:B14')
            ->getNumberFormat()
            ->setFormatCode('#,##0.00 ₽');

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(40);
    }

    private function createItemsSheet($sheet, array $order): void
    {
        $sheet->fromArray([[
            'Заказ',
            'Фото',
            'Товар',
            'Производитель',
            'Вариант',
            'SKU',
            'Количество',
            'Цена',
            'Сумма',
            'Product ID',
            'Image Path',
        ]], null, 'A1');

        $sheet->getStyle('A1:K1')->getFont()->setBold(true);

        $row = 2;

        foreach ($order['items'] as $item) {
            $imageRelative = $this->normalizeRelativeImagePath($item['image'] ?? null);
            $absoluteImage = $this->getImagePath($imageRelative);

            $sheet->fromArray([[
                $order['number'],
                '',
                $item['product_name'],
                $item['manufacturer'] ?? '',
                $item['variant_name'] ?? '',
                $item['sku'] ?? '',
                $item['quantity'],
                $item['price'],
                $item['total'],
                $item['product_id'] ?? '',
                $imageRelative ?? '',
            ]], null, 'A'.$row);

            $sheet->getStyle('H'.$row.':I'.$row)
                ->getNumberFormat()
                ->setFormatCode('#,##0.00 ₽');

            $sheet->getRowDimension($row)->setRowHeight(90);

            if ($absoluteImage) {
                $drawing = new Drawing();

                $drawing->setName((string) ($item['product_name'] ?? 'product'));
                $drawing->setDescription((string) ($item['product_name'] ?? 'product'));
                $drawing->setPath($absoluteImage);
                $drawing->setHeight(80);
                $drawing->setCoordinates('B'.$row);
                $drawing->setOffsetX(5);
                $drawing->setOffsetY(5);
                $drawing->setWorksheet($sheet);
            }

            // Keep a readable path for admin re-load even when a drawing is embedded.
            $sheet->setCellValue('K'.$row, $imageRelative ?? '');

            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(15);
        $sheet->getColumnDimension('C')->setWidth(35);
        $sheet->getColumnDimension('D')->setWidth(25);
        $sheet->getColumnDimension('E')->setWidth(25);
        $sheet->getColumnDimension('F')->setWidth(20);
        $sheet->getColumnDimension('G')->setWidth(15);
        $sheet->getColumnDimension('H')->setWidth(15);
        $sheet->getColumnDimension('I')->setWidth(15);
        $sheet->getColumnDimension('J')->setWidth(12);
        $sheet->getColumnDimension('K')->setWidth(40);
    }

    private function getImagePath(?string $image): ?string
    {
        $image = $this->normalizeRelativeImagePath($image);

        if (! $image) {
            return null;
        }

        $path = storage_path('app/public/'.$image);

        return file_exists($path) ? $path : null;
    }

    private function normalizeRelativeImagePath(mixed $image): ?string
    {
        if (is_array($image)) {
            $image = $image[0] ?? null;
        }

        if (! is_string($image)) {
            return null;
        }

        $image = trim($image);

        if ($image === '') {
            return null;
        }

        $image = ltrim($image, '/');

        if (str_starts_with($image, 'storage/')) {
            $image = substr($image, 8);
        }

        return $image !== '' ? $image : null;
    }

    private function createBonusesSheet($sheet, array $order): void
    {
        $sheet->fromArray([[
            'Заказ',
            'Бренд',
            'Товар',
            'Производитель',
            'Количество',
            'Product ID',
            'Bonus Product ID',
        ]], null, 'A1');

        $sheet->getStyle('A1:G1')->getFont()->setBold(true);

        $row = 2;

        foreach ($order['bonuses'] ?? [] as $bonus) {

            $sheet->fromArray([[
                $order['number'],
                $bonus['brandName'] ?? '',
                $bonus['name'] ?? '',
                $bonus['manufacturer'] ?? '',
                $bonus['quantity'] ?? 0,
                $bonus['productId'] ?? '',
                $bonus['bonusProductId'] ?? '',
            ]], null, 'A'.$row);

            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(25);
        $sheet->getColumnDimension('C')->setWidth(35);
        $sheet->getColumnDimension('D')->setWidth(25);
        $sheet->getColumnDimension('E')->setWidth(15);
        $sheet->getColumnDimension('F')->setWidth(15);
        $sheet->getColumnDimension('G')->setWidth(20);
    }

    public function all(): array
    {
        if (! is_dir($this->directory)) {
            return [];
        }

        $files = glob($this->directory.'/*.xlsx');

        $orders = [];

        foreach ($files as $file) {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);

            $sheet = $spreadsheet->getSheetByName('Заказ');

            if (! $sheet) {
                continue;
            }

            $orders[] = [
                'number' => $sheet->getCell('B1')->getValue(),
                'created_at' => $sheet->getCell('B2')->getValue(),
                'name' => $sheet->getCell('B3')->getValue(),
                'phone' => $sheet->getCell('B4')->getValue(),
                'email' => $sheet->getCell('B5')->getValue(),
                'city' => $sheet->getCell('B6')->getValue(),
                'address' => $sheet->getCell('B7')->getValue(),
                'comment' => $sheet->getCell('B8')->getValue(),
                'payment_method' => $sheet->getCell('B9')->getValue(),
                'promo_code' => $sheet->getCell('B10')->getValue(),
                'subtotal' => $sheet->getCell('B11')->getValue(),
                'discount' => $sheet->getCell('B12')->getValue(),
                'delivery' => $sheet->getCell('B13')->getValue(),
                'total' => $sheet->getCell('B14')->getValue(),
                'delivery_method' => $sheet->getCell('A15')->getValue() === 'Способ доставки'
                    ? $sheet->getCell('B15')->getValue()
                    : '',
                'file' => basename($file),
            ];
        }

        return array_reverse($orders);
    }

    public function find(string $number): ?array
    {
        $files = glob($this->directory.'/'.$number.'_*.xlsx');

        if (! $files) {
            return null;
        }

        $file = $files[0];

        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file);

        $orderSheet = $spreadsheet->getSheetByName('Заказ');
        $itemsSheet = $spreadsheet->getSheetByName('Товары');

        if (! $orderSheet) {
            return null;
        }

        $order = [
            'number' => $orderSheet->getCell('B1')->getValue(),
            'created_at' => $orderSheet->getCell('B2')->getValue(),
            'name' => $orderSheet->getCell('B3')->getValue(),
            'phone' => $orderSheet->getCell('B4')->getValue(),
            'email' => $orderSheet->getCell('B5')->getValue(),
            'city' => $orderSheet->getCell('B6')->getValue(),
            'address' => $orderSheet->getCell('B7')->getValue(),
            'comment' => $orderSheet->getCell('B8')->getValue(),
            'payment_method' => $orderSheet->getCell('B9')->getValue(),
            'promo_code' => $orderSheet->getCell('B10')->getValue(),
            'subtotal' => $orderSheet->getCell('B11')->getValue(),
            'discount' => $orderSheet->getCell('B12')->getValue(),
            'delivery' => $orderSheet->getCell('B13')->getValue(),
            'total' => $orderSheet->getCell('B14')->getValue(),
            'delivery_method' => $orderSheet->getCell('A15')->getValue() === 'Способ доставки'
                ? $orderSheet->getCell('B15')->getValue()
                : '',
            'file' => basename($file),
            'items' => [],
        ];

        if ($itemsSheet) {
            $headers = $itemsSheet->rangeToArray('A1:K1', null, true, true, true)[1] ?? [];
            $hasManufacturer = trim((string) ($headers['D'] ?? '')) === 'Производитель';

            $rows = $itemsSheet->toArray(null, true, true, true);
            array_shift($rows);

            $excelRowNumber = 2;

            foreach ($rows as $row) {
                if (empty($row['A'])) {
                    $excelRowNumber++;

                    continue;
                }

                if ($hasManufacturer) {
                    $productId = (int) ($row['J'] ?? 0) ?: null;
                    $imageFromCell = $row['K'] ?? $row['B'] ?? '';
                    $item = [
                        'number' => $row['A'],
                        'product_name' => $row['C'] ?? '',
                        'manufacturer' => $row['D'] ?? '',
                        'variant_name' => $row['E'] ?? '',
                        'sku' => $row['F'] ?? '',
                        'quantity' => $row['G'] ?? '',
                        'price' => $row['H'] ?? '',
                        'total' => $row['I'] ?? '',
                        'product_id' => $productId,
                    ];
                } else {
                    // Legacy sheet without manufacturer column.
                    $productId = null;
                    $imageFromCell = $row['B'] ?? '';
                    $item = [
                        'number' => $row['A'],
                        'product_name' => $row['C'] ?? '',
                        'manufacturer' => '',
                        'variant_name' => $row['D'] ?? '',
                        'sku' => $row['E'] ?? '',
                        'quantity' => $row['F'] ?? '',
                        'price' => $row['G'] ?? '',
                        'total' => $row['H'] ?? '',
                        'product_id' => null,
                    ];
                }

                $item['image'] = $this->resolveItemImage(
                    sheet: $itemsSheet,
                    orderNumber: (string) $order['number'],
                    excelRowNumber: $excelRowNumber,
                    imageFromCell: is_string($imageFromCell) ? $imageFromCell : null,
                    productId: $productId,
                );

                $order['items'][] = $item;
                $excelRowNumber++;
            }
        }

        return $order;
    }

    private function resolveItemImage(
        Worksheet $sheet,
        string $orderNumber,
        int $excelRowNumber,
        ?string $imageFromCell,
        ?int $productId,
    ): ?string {
        $fromCell = $this->normalizeRelativeImagePath($imageFromCell);

        if ($fromCell && Storage::disk('public')->exists($fromCell)) {
            return $fromCell;
        }

        if ($productId) {
            $product = Product::withTrashed()->find($productId);
            $fromProduct = $product?->mainImagePath();

            if ($fromProduct && Storage::disk('public')->exists($fromProduct)) {
                return $fromProduct;
            }
        }

        $fromDrawing = $this->extractDrawingImage($sheet, $orderNumber, $excelRowNumber);

        if ($fromDrawing) {
            return $fromDrawing;
        }

        return $fromCell;
    }

    private function extractDrawingImage(Worksheet $sheet, string $orderNumber, int $excelRowNumber): ?string
    {
        $coordinate = 'B'.$excelRowNumber;

        foreach ($sheet->getDrawingCollection() as $drawing) {
            if ($drawing->getCoordinates() !== $coordinate) {
                continue;
            }

            $relative = 'order-images/'.$orderNumber.'/row-'.$excelRowNumber;

            if ($drawing instanceof Drawing) {
                $sourcePath = $drawing->getPath();
                $extension = pathinfo((string) parse_url($sourcePath, PHP_URL_FRAGMENT), PATHINFO_EXTENSION)
                    ?: pathinfo($sourcePath, PATHINFO_EXTENSION)
                    ?: 'jpg';
                $relative .= '.'.strtolower($extension);

                $contents = @file_get_contents($sourcePath);

                if ($contents === false || $contents === '') {
                    return null;
                }

                Storage::disk('public')->put($relative, $contents);

                return $relative;
            }

            if ($drawing instanceof MemoryDrawing) {
                $relative .= '.png';
                ob_start();
                call_user_func($drawing->getRenderingFunction(), $drawing->getImageResource());
                $contents = ob_get_clean();

                if (! is_string($contents) || $contents === '') {
                    return null;
                }

                Storage::disk('public')->put($relative, $contents);

                return $relative;
            }
        }

        return null;
    }

    public function getFilePath(string $number)
    {
        $files = glob($this->directory.'/'.$number.'_*.xlsx');

        if (! $files) {
            return null;
        }

        return $files[0];
    }
}
