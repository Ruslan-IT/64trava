<div>

    <style>
        .order-details-page {
            padding: 24px;
            max-width: 1600px;
            margin: 0 auto;
        }

        /* Header */

        .order-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 24px;
        }

        .order-header-left {
            min-width: 0;
        }

        .order-title {
            font-size: 24px;
            line-height: 1.2;
            font-weight: 700;
            color: #111827;
            margin: 0 0 6px;
        }

        .order-date {
            font-size: 14px;
            color: #6b7280;
        }

        .order-header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        /* Buttons */

        .filament-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 38px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition:
                background-color .15s ease,
                border-color .15s ease,
                color .15s ease,
                box-shadow .15s ease;
            cursor: pointer;
        }

        .filament-button-primary {
            color: #ffffff;
            background: var(--primary-600, #16a34a);
            border: 1px solid var(--primary-600, #16a34a);
            box-shadow: 0 1px 2px rgba(22, 163, 74, .18);
        }

        .filament-button-primary:hover {
            background: var(--primary-700, #15803d);
            border-color: var(--primary-700, #15803d);
        }

        .filament-button-secondary {
            color: var(--primary-800, #166534);
            background: color-mix(in srgb, var(--primary-50, #f0fdf4) 80%, transparent);
            border: 1px solid color-mix(in srgb, var(--primary-300, #86efac) 75%, transparent);
        }

        .filament-button-secondary:hover {
            background: color-mix(in srgb, var(--primary-100, #dcfce7) 90%, transparent);
            border-color: var(--primary-400, #4ade80);
        }

        .filament-button-danger {
            color: #991b1b;
            background: #fef2f2;
            border: 1px solid #fecaca;
        }

        .filament-button-danger:hover {
            background: #fee2e2;
            border-color: #f87171;
        }

        /* Grid */

        .order-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 360px;
            gap: 24px;
            align-items: start;
        }

        .order-main {
            min-width: 0;
        }

        .order-sidebar {
            min-width: 0;
        }

        /* Cards */

        .filament-card {
            background: #ffffff;
            border: 1px solid var(--gray-200, #e5e7eb);
            border-radius: 12px;
            box-shadow: none;
            overflow: hidden;
        }

        .filament-card + .filament-card {
            margin-top: 24px;
        }

        .card-header {
            padding: 18px 20px;
            border-bottom: 1px solid var(--primary-100, #dcfce7);
            background: var(--primary-50, #f0fdf4);
        }

        .card-title {
            margin: 0;
            font-size: 16px;
            line-height: 1.4;
            font-weight: 600;
            color: var(--gray-900, #111827);
        }

        .card-description {
            margin-top: 4px;
            font-size: 13px;
            color: var(--gray-600, #4b5563);
        }

        .card-body {
            padding: 20px;
        }

        /* Customer */

        .customer-info {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px 32px;
        }

        .info-item {
            min-width: 0;
        }

        .info-label {
            display: block;
            margin-bottom: 5px;
            font-size: 12px;
            line-height: 1.4;
            font-weight: 500;
            color: #6b7280;
        }

        .info-value {
            font-size: 14px;
            line-height: 1.5;
            color: #111827;
            word-break: break-word;
        }

        .info-value a {
            color: var(--primary-700, #15803d);
            text-decoration: none;
        }

        .info-value a:hover {
            color: var(--primary-800, #166534);
            text-decoration: underline;
        }

        .info-item-full {
            grid-column: 1 / -1;
        }

        .comment-box {
            padding: 12px 14px;
            border-radius: 8px;
            background: var(--primary-50, #f0fdf4);
            border: 1px solid var(--primary-100, #dcfce7);
            color: var(--gray-700, #374151);
            white-space: pre-wrap;
        }

        /* Badges */

        .badge {
            display: inline-flex;
            align-items: center;
            min-height: 26px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            line-height: 1;
            font-weight: 600;
        }

        .badge-gray {
            background: #f3f4f6;
            color: #374151;
        }

        .badge-green {
            background: #dcfce7;
            color: #166534;
        }

        .badge-red {
            background: #fef2f2;
            color: #b91c1c;
        }

        .badge-orange {
            background: #fff7ed;
            color: #c2410c;
        }

        .payment-actions {
            margin-top: 20px;
            display: grid;
            gap: 12px;
        }

        .payment-receipt {
            margin-top: 18px;
        }

        .payment-receipt img {
            width: 100%;
            max-height: 320px;
            object-fit: contain;
            border: 1px solid color-mix(in srgb, var(--primary-200, #bbf7d0) 70%, transparent);
            border-radius: 8px;
            background: color-mix(in srgb, var(--primary-50, #f0fdf4) 50%, transparent);
        }

        .payment-receipt-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
        }

        .payment-reject-label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            color: var(--gray-700, #374151);
        }

        .payment-reject-input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid color-mix(in srgb, var(--gray-300, #d1d5db) 80%, transparent);
            border-radius: 8px;
            font-size: 14px;
            background: color-mix(in srgb, var(--gray-50, #f9fafb) 70%, transparent);
            color: var(--gray-900, #111827);
        }

        .payment-reject-input:focus {
            outline: none;
            border-color: var(--primary-500, #22c55e);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary-200, #bbf7d0) 70%, transparent);
        }

        .payment-reject-error {
            margin-top: 6px;
            color: #b91c1c;
            font-size: 13px;
        }

        .payment-empty-note {
            margin-top: 16px;
            color: var(--gray-600, #4b5563);
            font-size: 14px;
        }

        .aml-report-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 16px;
        }

        .aml-report-item {
            min-width: 0;
        }

        .aml-report-label {
            display: block;
            color: #6b7280;
            font-size: 12px;
        }

        .aml-report-value {
            display: block;
            margin-top: 2px;
            color: #111827;
            font-size: 14px;
            font-weight: 600;
            word-break: break-word;
        }

        .aml-signal {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 12px;
            align-items: start;
            padding: 10px 0;
            border-bottom: 1px solid #f3f4f6;
        }

        .aml-signal-key {
            color: #111827;
            font-size: 14px;
            font-weight: 650;
        }

        .aml-signal-hint {
            margin-top: 2px;
            color: #6b7280;
            font-size: 12px;
            line-height: 1.4;
        }

        .aml-signal-value {
            font-variant-numeric: tabular-nums;
            font-weight: 650;
            text-align: right;
        }

        .aml-signal-value.is-zero { color: #047857; }
        .aml-signal-value.is-risk { color: #b45309; }
        .aml-signal-value.is-caution { color: #a16207; }
        .aml-signal-value.is-info { color: #1f2937; }
        .aml-signal-value.is-missing { color: #6b7280; font-weight: 500; }

        .aml-json {
            margin-top: 8px;
            max-height: 360px;
            overflow: auto;
            padding: 12px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #f9fafb;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            line-height: 1.45;
            white-space: pre;
        }

        .dark .aml-report-value,
        .dark .aml-signal-key { color: #f9fafb; }
        .dark .aml-json { background: #111827; border-color: #374151; color: #e5e7eb; }

        @media (max-width: 720px) {
            .aml-report-grid { grid-template-columns: 1fr; }
        }

        /* Products */

        .products-table-wrapper {
            overflow-x: auto;
        }

        .products-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .products-table th {
            padding: 12px 16px;
            background: var(--primary-50, #f0fdf4);
            border-bottom: 1px solid var(--primary-100, #dcfce7);
            color: var(--gray-600, #4b5563);
            font-size: 12px;
            font-weight: 600;
            text-align: left;
            white-space: nowrap;
        }

        .products-table td {
            padding: 16px;
            border-bottom: 1px solid #f0f0f0;
            color: #374151;
            font-size: 14px;
            vertical-align: middle;
        }

        .products-table tbody tr:last-child td {
            border-bottom: none;
        }

        .products-table tbody tr:hover {
            background: var(--primary-50, #f0fdf4);
        }

        .product-image-wrapper {
            width: 64px;
            height: 64px;
            border-radius: 8px;
            overflow: hidden;
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-image-placeholder {
            color: #9ca3af;
            font-size: 11px;
            text-align: center;
        }

        .product-name {
            font-weight: 600;
            color: #111827;
            margin-bottom: 4px;
        }

        .product-variant {
            color: #6b7280;
            font-size: 13px;
        }

        .product-sku {
            color: #6b7280;
            font-size: 13px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        .product-price {
            white-space: nowrap;
            font-weight: 500;
            color: #374151;
        }

        .product-quantity {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 32px;
            padding: 5px 9px;
            border-radius: 7px;
            background: #f3f4f6;
            color: #374151;
            font-weight: 600;
            font-size: 13px;
        }

        .product-total {
            white-space: nowrap;
            font-weight: 700;
            color: #111827;
        }

        /* Summary */

        .summary-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .summary-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            font-size: 14px;
        }

        .summary-label {
            color: #6b7280;
        }

        .summary-value {
            color: #374151;
            font-weight: 500;
            white-space: nowrap;
        }

        .summary-discount {
            color: #059669;
        }

        .summary-divider {
            height: 1px;
            background: #e5e7eb;
            margin: 4px 0;
        }

        .summary-total {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding-top: 4px;
        }

        .summary-total-label {
            color: #111827;
            font-size: 15px;
            font-weight: 600;
        }

        .summary-total-value {
            color: #111827;
            font-size: 20px;
            font-weight: 700;
            white-space: nowrap;
        }

        /* Order number */

        .order-number-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 14px 16px;
            background: var(--primary-50, #f0fdf4);
            border: 1px solid var(--primary-100, #dcfce7);
            border-radius: 8px;
        }

        .order-number-label {
            color: #6b7280;
            font-size: 13px;
        }

        .order-number-value {
            color: #111827;
            font-size: 13px;
            font-weight: 600;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            text-align: right;
            word-break: break-all;
        }

        /* Empty */

        .empty-products {
            padding: 40px 20px;
            text-align: center;
            color: #6b7280;
        }

        /* Responsive */

        @media (max-width: 1100px) {
            .order-grid {
                grid-template-columns: 1fr;
            }

            .order-sidebar {
                order: -1;
            }
        }

        @media (max-width: 768px) {
            .order-details-page {
                padding: 16px;
            }

            .order-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .order-header-actions {
                width: 100%;
            }

            .order-header-actions .filament-button {
                flex: 1;
            }

            .customer-info {
                grid-template-columns: 1fr;
                gap: 16px;
            }

            .info-item-full {
                grid-column: auto;
            }

            .card-header,
            .card-body {
                padding: 16px;
            }

            .products-table th,
            .products-table td {
                padding: 12px;
            }
        }

        @media (max-width: 480px) {
            .order-title {
                font-size: 21px;
            }

            .product-image-wrapper {
                width: 52px;
                height: 52px;
            }

            .order-number-box {
                align-items: flex-start;
                flex-direction: column;
            }

            .order-number-value {
                text-align: left;
            }
        }

        /* Dark theme */

        .dark .order-title,
        .dark .card-title,
        .dark .info-value,
        .dark .product-name,
        .dark .product-total,
        .dark .summary-total-label,
        .dark .summary-total-value,
        .dark .order-number-value {
            color: #f9fafb;
        }

        .dark .order-date,
        .dark .card-description,
        .dark .info-label,
        .dark .summary-label,
        .dark .product-variant,
        .dark .product-sku,
        .dark .order-number-label,
        .dark .empty-products,
        .dark .payment-empty-note,
        .dark .payment-reject-label {
            color: var(--gray-400, #9ca3af);
        }

        .dark .filament-card {
            background: var(--gray-900, #111827);
            border-color: var(--gray-700, #374151);
        }

        .dark .card-header {
            background: color-mix(in oklab, var(--primary-950, #052e16) 55%, var(--gray-900, #111827));
            border-bottom-color: var(--gray-700, #374151);
        }

        .dark .filament-button-primary {
            color: #052e16;
            background: var(--primary-400, #4ade80);
            border-color: var(--primary-400, #4ade80);
            box-shadow: none;
        }

        .dark .filament-button-primary:hover {
            background: var(--primary-300, #86efac);
            border-color: var(--primary-300, #86efac);
        }

        .dark .filament-button-secondary {
            color: var(--primary-200, #bbf7d0);
            background: color-mix(in oklab, var(--primary-950, #052e16) 70%, var(--gray-900, #111827));
            border-color: var(--primary-700, #15803d);
        }

        .dark .filament-button-secondary:hover {
            background: color-mix(in oklab, var(--primary-900, #14532d) 65%, var(--gray-900, #111827));
            border-color: var(--primary-500, #22c55e);
        }

        .dark .filament-button-danger {
            color: #fecaca;
            background: #450a0a;
            border-color: #7f1d1d;
        }

        .dark .filament-button-danger:hover {
            background: #7f1d1d;
            border-color: #991b1b;
        }

        .dark .info-value a {
            color: var(--primary-400, #4ade80);
        }

        .dark .info-value a:hover {
            color: var(--primary-300, #86efac);
        }

        .dark .comment-box,
        .dark .order-number-box {
            background: color-mix(in oklab, var(--primary-950, #052e16) 45%, var(--gray-900, #111827));
            border-color: var(--gray-700, #374151);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .badge-gray {
            background: var(--gray-800, #1f2937);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .badge-green {
            background: color-mix(in oklab, var(--primary-900, #14532d) 75%, transparent);
            color: var(--primary-200, #bbf7d0);
        }

        .dark .badge-red {
            background: #450a0a;
            color: #fecaca;
        }

        .dark .badge-orange {
            background: #431407;
            color: #fdba74;
        }

        .dark .products-table th {
            background: color-mix(in oklab, var(--primary-950, #052e16) 55%, var(--gray-900, #111827));
            border-bottom-color: var(--gray-700, #374151);
            color: var(--gray-300, #d1d5db);
        }

        .dark .products-table td {
            border-bottom-color: var(--gray-800, #1f2937);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .products-table tbody tr:hover {
            background: color-mix(in oklab, var(--primary-950, #052e16) 40%, var(--gray-900, #111827));
        }

        .dark .product-image-wrapper {
            background: var(--gray-800, #1f2937);
            border-color: var(--gray-700, #374151);
        }

        .dark .product-image-placeholder {
            color: var(--gray-500, #6b7280);
        }

        .dark .product-price,
        .dark .summary-value {
            color: var(--gray-200, #e5e7eb);
        }

        .dark .product-quantity {
            background: var(--gray-800, #1f2937);
            color: var(--gray-100, #f3f4f6);
        }

        .dark .summary-discount {
            color: var(--primary-400, #4ade80);
        }

        .dark .summary-divider {
            background: var(--gray-700, #374151);
        }

        .dark .payment-receipt img {
            border-color: var(--gray-700, #374151);
            background: var(--gray-950, #030712);
        }

        .dark .payment-reject-input {
            background: var(--gray-950, #030712);
            border-color: var(--gray-700, #374151);
            color: #f9fafb;
        }

        .dark .payment-reject-input:focus {
            border-color: var(--primary-500, #22c55e);
            box-shadow: 0 0 0 3px color-mix(in oklab, var(--primary-700, #15803d) 45%, transparent);
        }
    </style>


    <div class="order-details-page">

        {{-- ============================================================
             HEADER
        ============================================================= --}}

        <div class="order-header">

            <div class="order-header-left">

                <h1 class="order-title">
                    Заказ {{ $order['number'] }}
                </h1>

                <div class="order-date">
                    {{ $order['created_at'] }}
                </div>

            </div>


            <div class="order-header-actions">

                <a
                    href="{{ url('/admin/orders') }}"
                    class="filament-button filament-button-secondary"
                >
                    ← Назад
                </a>

                <a
                    href="{{ route('admin.orders.download', $order['number']) }}"
                    class="filament-button filament-button-primary"
                >
                    Скачать Excel
                </a>

            </div>

        </div>


        {{-- ============================================================
             MAIN GRID
        ============================================================= --}}

        <div class="order-grid">


            {{-- ========================================================
                 LEFT COLUMN
            ========================================================= --}}

            <div class="order-main">


                {{-- ====================================================
                     PRODUCTS
                ===================================================== --}}

                <div class="filament-card">

                    <div class="card-header">

                        <h2 class="card-title">
                            Товары
                        </h2>

                        <div class="card-description">
                            Состав заказа
                        </div>

                    </div>


                    @if(!empty($order['items']))

                        <div class="products-table-wrapper">

                            <table class="products-table">

                                <thead>

                                <tr>
                                    <th>Фото</th>
                                    <th>Товар</th>
                                    <th>SKU</th>
                                    <th>Количество</th>
                                    <th>Цена</th>
                                    <th>Сумма</th>
                                </tr>

                                </thead>


                                <tbody>

                                @foreach($order['items'] as $item)



                                    <tr>

                                        {{-- Фото --}}

                                        <td>

                                            <div class="product-image-wrapper">
                                                @php
                                                    $itemImage = is_string($item['image'] ?? null)
                                                        ? ltrim($item['image'], '/')
                                                        : null;

                                                    if (is_string($itemImage) && str_starts_with($itemImage, 'storage/')) {
                                                        $itemImage = substr($itemImage, 8);
                                                    }

                                                    $itemImageUrl = filled($itemImage)
                                                        ? asset('storage/'.$itemImage)
                                                        : null;
                                                @endphp

                                                @if($itemImageUrl)
                                                    <img
                                                        src="{{ $itemImageUrl }}"
                                                        alt="{{ $item['product_name'] }}"
                                                        class="product-image"
                                                    >
                                                @else
                                                    <div class="product-image-placeholder">
                                                        Нет фото
                                                    </div>
                                                @endif
                                            </div>

                                        </td>


                                        {{-- Товар --}}

                                        <td>

                                            <div class="product-name">
                                                {{ $item['product_name'] }}
                                            </div>

                                            @if(!empty($item['variant_name']))

                                                <div class="product-variant">
                                                    {{ $item['variant_name'] }}
                                                </div>

                                            @endif

                                        </td>


                                        {{-- SKU --}}

                                        <td>

                                                <span class="product-sku">
                                                    {{ $item['sku'] ?: '—' }}
                                                </span>

                                        </td>


                                        {{-- Количество --}}

                                        <td>

                                                <span class="product-quantity">
                                                    {{ $item['quantity'] }}
                                                </span>

                                        </td>


                                        {{-- Цена --}}

                                        <td>

                                                <span class="product-price">
                                                   {{ $item['price'] }}
                                                </span>

                                        </td>


                                        {{-- Сумма --}}

                                        <td>

                                            <span class="product-total">
                                               {{ $item['total'] }}
                                            </span>

                                        </td>

                                    </tr>

                                @endforeach

                                </tbody>

                            </table>

                        </div>

                    @else

                        <div class="empty-products">
                            В заказе нет товаров
                        </div>

                    @endif

                </div>


                {{-- ====================================================
                     CUSTOMER
                ===================================================== --}}

                <div class="filament-card">

                    <div class="card-header">

                        <h2 class="card-title">
                            Данные клиента
                        </h2>

                        <div class="card-description">
                            Контактная и адресная информация
                        </div>

                    </div>


                    <div class="card-body">

                        <div class="customer-info">


                            {{-- Имя --}}

                            <div class="info-item">

                                <span class="info-label">
                                    Имя
                                </span>

                                <div class="info-value">
                                    {{ $order['name'] ?: '—' }}
                                </div>

                            </div>


                            {{-- Телефон --}}

                            <div class="info-item">

                                <span class="info-label">
                                    Телефон
                                </span>

                                <div class="info-value">

                                    @if(!empty($order['phone']))

                                        <a href="tel:{{ $order['phone'] }}">
                                            {{ $order['phone'] }}
                                        </a>

                                    @else

                                        —

                                    @endif

                                </div>

                            </div>


                            {{-- Email --}}

                            <div class="info-item">

                                <span class="info-label">
                                    Email
                                </span>

                                <div class="info-value">

                                    @if(!empty($order['email']))

                                        <a href="mailto:{{ $order['email'] }}">
                                            {{ $order['email'] }}
                                        </a>

                                    @else

                                        —

                                    @endif

                                </div>

                            </div>


                            {{-- Город --}}

                            <div class="info-item">

                                <span class="info-label">
                                    Город
                                </span>

                                <div class="info-value">
                                    {{ $order['city'] ?: '—' }}
                                </div>

                            </div>


                            {{-- Адрес --}}

                            <div class="info-item info-item-full">

                                <span class="info-label">
                                    Адрес доставки
                                </span>

                                <div class="info-value">
                                    {{ $order['address'] ?: '—' }}
                                </div>

                            </div>


                            {{-- Комментарий --}}

                            @if(!empty($order['comment']))

                                <div class="info-item info-item-full">

                                    <span class="info-label">
                                        Комментарий
                                    </span>

                                    <div class="info-value comment-box">
                                        {{ $order['comment'] }}
                                    </div>

                                </div>

                            @endif

                        </div>

                    </div>

                </div>


            </div>


            {{-- ========================================================
                 RIGHT COLUMN
            ========================================================= --}}

            <div class="order-sidebar">


                {{-- ====================================================
                     ORDER INFO
                ===================================================== --}}

                <div class="filament-card">

                    <div class="card-header">

                        <h2 class="card-title">
                            Информация о заказе
                        </h2>

                    </div>


                    <div class="card-body">

                        <div class="order-number-box">

                            <span class="order-number-label">
                                Номер заказа
                            </span>

                            <span class="order-number-value">
                                {{ $order['number'] }}
                            </span>

                        </div>


                        <div style="height: 18px;"></div>


                        <div class="summary-list">

                            {{-- Дата --}}

                            <div class="summary-row">

                                <span class="summary-label">
                                    Дата
                                </span>

                                <span class="summary-value">
                                    {{ $order['created_at'] }}
                                </span>

                            </div>


                            {{-- Оплата --}}

                            <div class="summary-row">

                                <span class="summary-label">
                                    Оплата
                                </span>

                                <span class="summary-value">
                                    <span class="badge badge-green">
                                        {{ $order['payment_method'] ?: 'Не указано' }}
                                    </span>
                                </span>

                            </div>

                            @if($this->orderPayment)
                                <div class="summary-row">
                                    <span class="summary-label">
                                        Статус оплаты
                                    </span>
                                    <span class="summary-value">
                                        @php
                                            $statusBadge = match ($this->orderPayment->status) {
                                                \App\Support\OrderPaymentStatus::PAID => 'badge-green',
                                                \App\Support\OrderPaymentStatus::REJECTED,
                                                \App\Support\OrderPaymentStatus::EXPIRED => 'badge-red',
                                                \App\Support\OrderPaymentStatus::UNDERPAID => 'badge-orange',
                                                \App\Support\OrderPaymentStatus::REVIEW => 'badge-green',
                                                default => 'badge-gray',
                                            };
                                        @endphp
                                        <span class="badge {{ $statusBadge }}">
                                            {{ $this->paymentStatusLabel() }}
                                        </span>
                                    </span>
                                </div>
                            @endif


                            {{-- Промокод --}}

                            @if(!empty($order['promo_code']))

                                <div class="summary-row">

                                    <span class="summary-label">
                                        Промокод
                                    </span>

                                    <span class="summary-value">
                                        <span class="badge badge-gray">
                                            {{ $order['promo_code'] }}
                                        </span>
                                    </span>

                                </div>

                            @endif

                        </div>

                    </div>

                </div>


                @if($this->orderPayment)
                    @php
                        $payment = $this->orderPayment;
                        $isFlowPay = $payment->isFlowPay();
                        $isManualCrypto = $payment->isManualCrypto();
                        $cryptoIncoming = $this->cryptoIncoming;
                        $amlCheck = $cryptoIncoming?->latestAmlCheck;
                        $amlWarning = $cryptoIncoming
                            ? \App\Support\CryptoAmlStatus::managerWarning($cryptoIncoming->aml_status)
                            : null;
                        $amlNeedsAttention = $cryptoIncoming
                            && \App\Support\CryptoAmlStatus::requiresManagerAttention($cryptoIncoming->aml_status);
                        $amlIsChecking = $cryptoIncoming
                            && $cryptoIncoming->aml_status === \App\Support\CryptoAmlStatus::CHECKING;
                        $amlAlreadyBilled = $cryptoIncoming
                            && in_array($cryptoIncoming->aml_status, \App\Support\CryptoAmlStatus::terminalBilled(), true);
                        $canRunAml = $isManualCrypto
                            && $cryptoIncoming
                            && $cryptoIncoming->isAssigned()
                            && ! $amlIsChecking;
                        $paymentCardTitle = $isFlowPay
                            ? 'Оплата FlowPay'
                            : ($isManualCrypto ? 'Оплата криптовалютой' : 'Оплата СБП');
                        $paymentCardDescription = $isFlowPay
                            ? 'Статус криптоплатежа. Подтверждение приходит по webhook FlowPay.'
                            : ($isManualCrypto
                                ? 'Ручной BTC/USDT. AML — отдельно от статуса оплаты. Подтверждение только менеджером.'
                                : 'Чек покупателя и подтверждение поступления денег');
                    @endphp
                    <div class="filament-card">
                        <div class="card-header">
                            <h2 class="card-title">
                                {{ $paymentCardTitle }}
                            </h2>
                            <div class="card-description">
                                {{ $paymentCardDescription }}
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="summary-list">
                                <div class="summary-row">
                                    <span class="summary-label">Статус оплаты</span>
                                    <span class="summary-value">
                                        {{ $this->paymentStatusLabel() }}
                                    </span>
                                </div>

                                <div class="summary-row">
                                    <span class="summary-label">Сумма</span>
                                    <span class="summary-value">
                                        {{ number_format((float) $payment->amount, 0, '.', ' ') }} ₽
                                    </span>
                                </div>

                                @if($isFlowPay)
                                    @if(filled($payment->charge_amount))
                                        <div class="summary-row">
                                            <span class="summary-label">Сумма FlowPay</span>
                                            <span class="summary-value">
                                                {{ number_format((float) $payment->charge_amount, 2, '.', ' ') }}
                                                {{ $payment->charge_currency ?: 'USD' }}
                                            </span>
                                        </div>
                                    @endif

                                    @if(filled($payment->external_id))
                                        <div class="summary-row">
                                            <span class="summary-label">Charge ID</span>
                                            <span class="summary-value">
                                                {{ $payment->external_id }}
                                            </span>
                                        </div>
                                    @endif

                                    @if(filled($payment->pay_currency) || filled($payment->pay_amount))
                                        <div class="summary-row">
                                            <span class="summary-label">Крипта</span>
                                            <span class="summary-value">
                                                {{ trim(($payment->pay_amount ?: '').' '.($payment->pay_currency ?: '')) ?: '—' }}
                                            </span>
                                        </div>
                                    @endif
                                @elseif($isManualCrypto)
                                    <div class="summary-row">
                                        <span class="summary-label">К оплате</span>
                                        <span class="summary-value">
                                            {{ trim(($payment->pay_amount ?: '').' '.($payment->pay_currency ?: '')) ?: '—' }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Сеть счёта</span>
                                        <span class="summary-value">
                                            {{ data_get($payment->payment_details, 'network', '—') }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Адрес счёта</span>
                                        <span class="summary-value" style="word-break:break-all;">
                                            {{ data_get($payment->payment_details, 'wallet_address', '—') }}
                                        </span>
                                    </div>
                                    <div class="summary-row">
                                        <span class="summary-label">Счёт действует до</span>
                                        <span class="summary-value">
                                            {{ $payment->expires_at?->format('d.m.Y H:i') ?: '—' }}
                                        </span>
                                    </div>
                                @else
                                    <div class="summary-row">
                                        <span class="summary-label">Чек загружен</span>
                                        <span class="summary-value">
                                            {{ $payment->receipt_uploaded_at?->format('d.m.Y H:i') ?: '—' }}
                                        </span>
                                    </div>
                                @endif

                                @if($payment->paid_at)
                                    <div class="summary-row">
                                        <span class="summary-label">Подтверждён</span>
                                        <span class="summary-value">
                                            {{ $payment->paid_at->format('d.m.Y H:i') }}
                                        </span>
                                    </div>
                                @endif

                                @if(filled($payment->rejection_reason))
                                    <div class="summary-row">
                                        <span class="summary-label">Причина отказа</span>
                                        <span class="summary-value">
                                            {{ $payment->rejection_reason }}
                                        </span>
                                    </div>
                                @endif
                            </div>

                            @if($isManualCrypto)
                                <div class="summary-list" style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(0,0,0,.08);">
                                    <div class="summary-row">
                                        <span class="summary-label">Входящая TX</span>
                                        <span class="summary-value">
                                            {{ $cryptoIncoming?->isAssigned() ? 'Сопоставлена' : 'Ещё не сопоставлена' }}
                                        </span>
                                    </div>

                                    @if($cryptoIncoming)
                                        <div class="summary-row">
                                            <span class="summary-label">Валюта</span>
                                            <span class="summary-value">{{ $cryptoIncoming->assetLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Сеть</span>
                                            <span class="summary-value">{{ $cryptoIncoming->networkLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Сумма TX</span>
                                            <span class="summary-value">{{ $cryptoIncoming->amount }} {{ $cryptoIncoming->assetLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">TXID</span>
                                            <span class="summary-value" style="word-break:break-all;">{{ $cryptoIncoming->txid }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Адрес получения</span>
                                            <span class="summary-value" style="word-break:break-all;">{{ $cryptoIncoming->to_address }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Подтверждения</span>
                                            <span class="summary-value">{{ $cryptoIncoming->confirmations ?? 0 }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Обнаружена</span>
                                            <span class="summary-value">{{ $cryptoIncoming->detected_at?->format('d.m.Y H:i') ?: '—' }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Match</span>
                                            <span class="summary-value">{{ $cryptoIncoming->matchStatusLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">AML статус</span>
                                            <span class="summary-value">{{ $cryptoIncoming->amlStatusLabel() }}</span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">riskScore</span>
                                            <span class="summary-value">
                                                {{ $amlCheck?->rawRiskScore() ?? $cryptoIncoming->aml_risk_score ?? '—' }}
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">Provider category</span>
                                            <span class="summary-value">
                                                {{ $cryptoIncoming->aml_provider_category ?: '—' }}
                                                @if($cryptoIncoming->aml_provider_category)
                                                    ({{ $cryptoIncoming->providerCategoryLabel() }})
                                                @endif
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">reportId</span>
                                            <span class="summary-value" style="word-break:break-all;">
                                                {{ $amlCheck?->report_id ?: '—' }}
                                            </span>
                                        </div>
                                        <div class="summary-row">
                                            <span class="summary-label">AML проверено</span>
                                            <span class="summary-value">
                                                {{ $cryptoIncoming->aml_checked_at?->format('d.m.Y H:i') ?: '—' }}
                                            </span>
                                        </div>
                                        @if(filled($amlCheck?->error_message))
                                            <div class="summary-row">
                                                <span class="summary-label">Ошибка AML</span>
                                                <span class="summary-value" style="word-break:break-word;">
                                                    {{ $amlCheck->error_message }}
                                                </span>
                                            </div>
                                        @endif
                                        @if($cryptoIncoming->explorerUrl())
                                            <div class="summary-row">
                                                <span class="summary-label">Explorer</span>
                                                <span class="summary-value">
                                                    <a href="{{ $cryptoIncoming->explorerUrl() }}" target="_blank" rel="noopener">
                                                        Открыть в explorer
                                                    </a>
                                                </span>
                                            </div>
                                        @endif
                                    @endif

                                    @php
                                        $unresolvedIncoming = $this->unresolvedCryptoIncoming;
                                    @endphp
                                    @if($unresolvedIncoming->isNotEmpty())
                                        <div class="payment-empty-note" style="margin-top:0.75rem;border-left:3px solid #c2410c;padding-left:0.75rem;">
                                            Есть несопоставленные входящие транзакции. Заказ вручную не выбирается автоматически.
                                        </div>
                                        @foreach($unresolvedIncoming as $unresolvedTx)
                                            <div class="summary-list" style="margin-top:0.75rem;">
                                                <div class="summary-row">
                                                    <span class="summary-label">TXID</span>
                                                    <span class="summary-value" style="word-break:break-all;">{{ $unresolvedTx->txid }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Сумма / Match</span>
                                                    <span class="summary-value">
                                                        {{ $unresolvedTx->amount }} {{ $unresolvedTx->assetLabel() }}
                                                        · {{ $unresolvedTx->matchStatusLabel() }}
                                                        @if($unresolvedTx->needsManualResolution())
                                                            · {{ $unresolvedTx->holdReasonLabel() }}
                                                        @endif
                                                        @if($unresolvedTx->occurred_at)
                                                            · {{ $unresolvedTx->occurred_at->format('d.m.Y H:i') }}
                                                        @endif
                                                    </span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Адрес</span>
                                                    <span class="summary-value" style="word-break:break-all;">{{ $unresolvedTx->to_address }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Подтверждения</span>
                                                    <span class="summary-value">{{ $unresolvedTx->confirmations ?? 0 }}</span>
                                                </div>
                                                <div class="summary-row">
                                                    <span class="summary-label">Ручное решение</span>
                                                    <span class="summary-value">
                                                        <a href="{{ $this->cryptoIncomingViewUrl($unresolvedTx) }}">
                                                            Открыть TX и выбрать заказ
                                                        </a>
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                    @endif

                                    @php
                                        try {
                                            $amlUsageLabel = app(\App\Services\CryptoAmlCheckService::class)->usageSnapshot()['label'] ?? null;
                                        } catch (\Throwable) {
                                            $amlUsageLabel = 'Остаток AML недоступен';
                                        }
                                    @endphp
                                    @if($amlUsageLabel)
                                        <div class="summary-row">
                                            <span class="summary-label">Остаток GetBlock</span>
                                            <span class="summary-value" style="word-break:break-word;">{{ $amlUsageLabel }}</span>
                                        </div>
                                    @endif
                                </div>

                                @if($amlWarning)
                                    <div class="payment-empty-note" style="margin-top:0.75rem;{{ $amlNeedsAttention ? 'border-left:3px solid #c2410c;padding-left:0.75rem;' : '' }}">
                                        {{ $amlWarning }}
                                    </div>
                                @endif

                                <div class="payment-actions" style="margin-top:0.75rem;">
                                    <button
                                        type="button"
                                        wire:click="refreshGetBlockAmlUsage"
                                        class="filament-button filament-button-secondary"
                                        style="width:100%;"
                                    >
                                        Проверить GetBlock.net (ping)
                                    </button>
                                </div>

                                @if($amlNeedsAttention && $amlCheck && is_array($amlCheck->response_payload))
                                    <details style="margin-top:0.75rem;">
                                        <summary>Детали ответа GetBlock</summary>
                                        <pre style="white-space:pre-wrap;word-break:break-word;font-size:12px;max-height:240px;overflow:auto;">{{ json_encode($amlCheck->response_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                                    </details>
                                @elseif($amlNeedsAttention && filled($amlCheck?->error_message))
                                    <div class="payment-empty-note" style="margin-top:0.75rem;">
                                        Ошибка AML: {{ $amlCheck->error_message }}
                                    </div>
                                @endif

                                @if($amlIsChecking)
                                    <div class="payment-empty-note" style="margin-top:0.75rem;">
                                        AML-проверка выполняется. Не запускайте повторный платный запрос, пока статус CHECKING.
                                        Если воркер упал — снимите зависание (без HTTP) и при необходимости сделайте «Повторная AML».
                                    </div>
                                    <div class="payment-actions" style="margin-top:0.75rem;">
                                        <button
                                            type="button"
                                            wire:click="abandonCryptoAmlChecking"
                                            wire:confirm="Снять зависание CHECKING без нового запроса к GetBlock? Статус станет UNKNOWN."
                                            class="filament-button filament-button-secondary"
                                            style="width:100%;"
                                        >
                                            Снять зависание AML (без HTTP)
                                        </button>
                                    </div>
                                @elseif($canRunAml)
                                    <div class="payment-actions" style="margin-top:1rem;">
                                        @if($amlAlreadyBilled)
                                            <button
                                                type="button"
                                                wire:click="runCryptoAmlCheck(true)"
                                                wire:confirm="Повторная AML-проверка — платный запрос к GetBlock. GetBlock не даёт Idempotency-Key для AML. Продолжить?"
                                                class="filament-button filament-button-secondary"
                                                style="width:100%;"
                                            >
                                                Повторная AML (платно)
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="runCryptoAmlCheck(false)"
                                                wire:confirm="Запуск AML GetBlock — платный запрос. Продолжить?"
                                                class="filament-button filament-button-secondary"
                                                style="width:100%;"
                                            >
                                                Запустить AML (платно)
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            @endif

                            @if(! $isFlowPay && ! $isManualCrypto)
                                @if(filled($payment->receipt_path))
                                    <div class="payment-receipt">
                                        @php
                                            $receiptIsImage = in_array(
                                                strtolower(pathinfo($payment->receipt_path, PATHINFO_EXTENSION)),
                                                ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                                                true
                                            );
                                        @endphp

                                        @if($receiptIsImage)
                                            <a
                                                href="{{ route('admin.orders.receipt', $order['number']) }}"
                                                target="_blank"
                                                rel="noopener"
                                                style="display:block;"
                                            >
                                                <img
                                                    src="{{ route('admin.orders.receipt', $order['number']) }}"
                                                    alt="Чек оплаты"
                                                >
                                            </a>
                                        @endif

                                        <div class="payment-receipt-actions">
                                            <button
                                                type="button"
                                                wire:click="downloadReceipt"
                                                class="filament-button filament-button-secondary"
                                            >
                                                Скачать чек
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div class="payment-empty-note">
                                        Покупатель ещё не загрузил чек.
                                    </div>
                                @endif
                            @endif

                            @if($payment->canBeConfirmed() || $payment->canBeRejected())
                                <div class="payment-actions">
                                    @if($payment->canBeConfirmed())
                                        <button
                                            type="button"
                                            wire:click="confirmPayment"
                                            wire:confirm="{{ $this->cryptoConfirmConfirmText() }}"
                                            class="filament-button filament-button-primary"
                                            style="width:100%;"
                                        >
                                            Деньги поступили — оплачен
                                        </button>
                                    @endif

                                    @if($payment->canBeRejected())
                                        <div>
                                            <label
                                                for="rejectionReason"
                                                class="payment-reject-label"
                                            >
                                                Причина отклонения
                                            </label>
                                            <textarea
                                                id="rejectionReason"
                                                wire:model="rejectionReason"
                                                rows="3"
                                                class="payment-reject-input"
                                                placeholder="Например: неверная сумма перевода"
                                            ></textarea>
                                            @error('rejectionReason')
                                                <div class="payment-reject-error">{{ $message }}</div>
                                            @enderror
                                        </div>

                                        <button
                                            type="button"
                                            wire:click="rejectPayment"
                                            wire:confirm="{{ $isManualCrypto ? 'Отклонить этот криптоплатёж?' : 'Отклонить этот чек?' }}"
                                            class="filament-button filament-button-danger"
                                            style="width:100%;"
                                        >
                                            Отклонить оплату
                                        </button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($isManualCrypto && $cryptoIncoming)
                        @include('filament.pages.partials.aml-getblock-report', ['incoming' => $cryptoIncoming])
                    @endif
                @endif


                {{-- ====================================================
                     TOTALS
                ===================================================== --}}

                <div class="filament-card">

                    <div class="card-header">

                        <h2 class="card-title">
                            Итого
                        </h2>

                    </div>


                    <div class="card-body">

                        <div class="summary-list">


                            {{-- Сумма товаров --}}

                            <div class="summary-row">

                                <span class="summary-label">
                                    Товары
                                </span>

                                <span class="summary-value">
                                    {{ number_format((float) $order['subtotal'], 0, '.', ' ') }} ₽
                                </span>

                            </div>


                            {{-- Скидка --}}

                            @if((float) $order['discount'] > 0)

                                <div class="summary-row">

                                    <span class="summary-label">
                                        Скидка
                                    </span>

                                    <span class="summary-value summary-discount">
                                        −{{ number_format((float) $order['discount'], 0, '.', ' ') }} ₽
                                    </span>

                                </div>

                            @endif


                            {{-- Доставка --}}

                            <div class="summary-row">

                                <span class="summary-label">
                                    Доставка
                                </span>

                                <span class="summary-value">

                                    @if((float) $order['delivery'] > 0)

                                        {{ number_format((float) $order['delivery'], 0, '.', ' ') }} ₽

                                    @else

                                        Бесплатно

                                    @endif

                                </span>

                            </div>


                            <div class="summary-divider"></div>


                            {{-- Всего --}}

                            <div class="summary-total">

                                <span class="summary-total-label">
                                    Итого
                                </span>

                                <span class="summary-total-value">
                                    {{ number_format((float) $order['total'], 0, '.', ' ') }} ₽
                                </span>

                            </div>


                        </div>

                    </div>

                </div>


                {{-- ====================================================
                     DOWNLOAD
                ===================================================== --}}

                <div class="filament-card">

                    <div class="card-body">

                        <a
                            href="{{ route('admin.orders.download', $order['number']) }}"
                            class="filament-button filament-button-primary"
                            style="width: 100%;"
                        >
                            Скачать заказ в Excel
                        </a>

                    </div>

                </div>


            </div>

        </div>

    </div>

</div>
