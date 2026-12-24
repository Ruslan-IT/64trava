<div>

    <style>
        .orders-page {
            padding: 24px;
        }

        .orders-title {
            font-size: 26px;
            font-weight: 700;
            margin-bottom: 24px;
            color: var(--gray-950, #111827);
        }

        .orders-table-wrapper {
            width: 100%;
            overflow-x: auto;
            background: #ffffff;
            border: 1px solid var(--gray-200, #e5e7eb);
            border-radius: 12px;
        }

        .orders-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .orders-table th {
            padding: 14px 16px;
            background: var(--primary-50, #f0fdf4);
            border-bottom: 1px solid var(--gray-200, #e5e7eb);
            font-size: 13px;
            font-weight: 600;
            color: var(--gray-700, #374151);
            text-align: left;
            white-space: nowrap;
        }

        .orders-table td {
            padding: 16px;
            border-bottom: 1px solid var(--gray-100, #f3f4f6);
            vertical-align: middle;
            color: var(--gray-700, #374151);
        }

        .orders-table tbody tr:last-child td {
            border-bottom: none;
        }

        .orders-table tbody tr:hover {
            background: var(--primary-50, #f0fdf4);
        }

        .order-number {
            color: var(--primary-700, #15803d);
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
        }

        .order-number:hover {
            color: var(--primary-800, #166534);
            text-decoration: underline;
        }

        .order-total {
            font-weight: 700;
            white-space: nowrap;
            color: var(--gray-950, #111827);
        }

        .payment-status {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            background: var(--gray-100, #f3f4f6);
            color: var(--gray-700, #374151);
        }

        .payment-status.is-pending {
            background: var(--primary-50, #ecfdf5);
            color: var(--primary-700, #047857);
        }

        .payment-status.is-review {
            background: var(--primary-100, #dcfce7);
            color: var(--primary-800, #166534);
        }

        .payment-status.is-paid {
            background: var(--primary-200, #bbf7d0);
            color: var(--primary-950, #14532d);
        }

        .payment-status.is-rejected,
        .payment-status.is-expired {
            background: #fef2f2;
            color: #b91c1c;
        }

        .payment-status.is-underpaid {
            background: #fff7ed;
            color: #c2410c;
        }

        .download-button {
            display: inline-block;
            padding: 8px 12px;
            border-radius: 7px;
            background: var(--primary-100, #dcfce7);
            color: var(--primary-800, #166534);
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            border: 1px solid var(--primary-300, #86efac);
        }

        .download-button:hover {
            background: var(--primary-200, #bbf7d0);
        }

        .empty-orders {
            padding: 50px 20px;
            text-align: center;
            color: var(--gray-500, #6b7280);
        }

        .orders-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        .orders-toolbar .orders-title {
            margin-bottom: 0;
        }

        .delete-all-orders-button {
            border: 0;
            border-radius: 8px;
            background: #b91c1c;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            padding: 10px 16px;
            cursor: pointer;
        }

        .delete-all-orders-panel {
            margin-bottom: 20px;
            padding: 16px;
            border: 1px solid #fecaca;
            border-radius: 12px;
            background: #fef2f2;
            color: #7f1d1d;
        }

        .delete-all-orders-panel p {
            margin: 0 0 10px;
        }

        .delete-all-orders-panel input {
            width: 100%;
            max-width: 420px;
            margin: 8px 0 12px;
            padding: 8px 10px;
            border: 1px solid #fca5a5;
            border-radius: 8px;
        }

        .delete-all-orders-actions {
            display: flex;
            gap: 8px;
        }

        .delete-all-orders-cancel {
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background: #ffffff;
            color: #111827;
            font-weight: 600;
            padding: 8px 12px;
            cursor: pointer;
        }

        .delete-all-orders-error {
            color: #b91c1c;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .dark .orders-title {
            color: #f9fafb;
        }

        .dark .orders-table-wrapper {
            background: var(--gray-900, #111827);
            border-color: var(--gray-700, #374151);
        }

        .dark .orders-table th {
            background: color-mix(in oklab, var(--primary-950, #052e16) 70%, var(--gray-900, #111827));
            border-bottom-color: var(--gray-700, #374151);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .orders-table td {
            border-bottom-color: var(--gray-800, #1f2937);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .orders-table tbody tr:hover {
            background: color-mix(in oklab, var(--primary-950, #052e16) 55%, var(--gray-900, #111827));
        }

        .dark .order-number {
            color: var(--primary-400, #4ade80);
        }

        .dark .order-number:hover {
            color: var(--primary-300, #86efac);
        }

        .dark .order-total {
            color: #f9fafb;
        }

        .dark .payment-status {
            background: var(--gray-800, #1f2937);
            color: var(--gray-200, #e5e7eb);
        }

        .dark .payment-status.is-pending {
            background: color-mix(in oklab, var(--primary-950, #052e16) 80%, transparent);
            color: var(--primary-300, #86efac);
        }

        .dark .payment-status.is-review {
            background: color-mix(in oklab, var(--primary-900, #14532d) 75%, transparent);
            color: var(--primary-200, #bbf7d0);
        }

        .dark .payment-status.is-paid {
            background: color-mix(in oklab, var(--primary-800, #166534) 70%, transparent);
            color: var(--primary-100, #dcfce7);
        }

        .dark .payment-status.is-rejected,
        .dark .payment-status.is-expired {
            background: #450a0a;
            color: #fecaca;
        }

        .dark .payment-status.is-underpaid {
            background: #431407;
            color: #fdba74;
        }

        .dark .download-button {
            background: color-mix(in oklab, var(--primary-950, #052e16) 75%, var(--gray-900, #111827));
            color: var(--primary-200, #bbf7d0);
            border-color: var(--primary-700, #15803d);
        }

        .dark .download-button:hover {
            background: color-mix(in oklab, var(--primary-900, #14532d) 70%, var(--gray-900, #111827));
        }

        .dark .empty-orders {
            color: var(--gray-400, #9ca3af);
        }

        .dark .delete-all-orders-panel {
            background: #450a0a;
            border-color: #7f1d1d;
            color: #fecaca;
        }

        .dark .delete-all-orders-panel input,
        .dark .delete-all-orders-cancel {
            background: #111827;
            color: #f9fafb;
            border-color: #7f1d1d;
        }
    </style>


    <div class="orders-page">

        <div class="orders-toolbar">
            <div class="orders-title">
                Заказы
            </div>

            <button
                type="button"
                class="delete-all-orders-button"
                wire:click="beginDeleteAllOrders"
            >
                Удалить все заказы
            </button>
        </div>

        @if($confirmingDeleteAll)
            <div class="delete-all-orders-panel">
                <p>Удаление заказов необратимо. Будут удалены заказы и связанные с ними платёжные данные.</p>
                <p>Заказов к удалению: <strong>{{ $ordersToDelete }}</strong></p>
                <p>Для подтверждения введите фразу <strong>УДАЛИТЬ ВСЕ ЗАКАЗЫ</strong>.</p>

                <input
                    type="text"
                    wire:model="deleteConfirmation"
                    autocomplete="off"
                >

                @error('deleteConfirmation')
                    <div class="delete-all-orders-error">{{ $message }}</div>
                @enderror

                <div class="delete-all-orders-actions">
                    <button
                        type="button"
                        class="delete-all-orders-button"
                        wire:click="deleteAllOrders"
                    >
                        Подтвердить удаление
                    </button>

                    <button
                        type="button"
                        class="delete-all-orders-cancel"
                        wire:click="cancelDeleteAllOrders"
                    >
                        Отмена
                    </button>
                </div>
            </div>
        @endif

        <div class="orders-table-wrapper">

            <table class="orders-table">

                <thead>
                <tr>
                    <th>№ заказа</th>
                    <th>Дата</th>
                    <th>Клиент</th>
                    <th>Телефон</th>
                    <th>Email</th>
                  {{--  <th>Город</th>
                    <th>Адрес</th>--}}
                    <th>Итого</th>
                    <th>Оплата</th>
                    <th>Excel</th>
                </tr>
                </thead>

                <tbody>

                @forelse($orders as $order)
                    @php
                        $paymentStatus = $paymentStatuses[$order['number']] ?? null;
                    @endphp

                    <tr>

                        <td>
                            <a
                                href="{{ url('/admin/orders/' . $order['number']) }}"
                                class="order-number"
                            >
                                {{ $order['number'] }}
                            </a>
                        </td>

                        <td>
                            {{ $order['created_at'] }}
                        </td>

                        <td>
                            {{ $order['name'] }}
                        </td>

                        <td>
                            {{ $order['phone'] }}
                        </td>

                        <td>
                            {{ $order['email'] }}
                        </td>

                        <td class="order-total">
                            {{ number_format((float) $order['total'], 0, '.', ' ') }} ₽
                        </td>

                        <td>
                            @if($paymentStatus)
                                <span class="payment-status is-{{ $paymentStatus['status'] }}">
                                    {{ $paymentStatus['method'] ?? 'Оплата' }}: {{ $paymentStatus['label'] }}
                                </span>
                            @else
                                —
                            @endif
                        </td>

                        <td>
                            <a
                                href="{{ route('admin.orders.download', $order['number']) }}"
                                class="download-button"
                            >
                                Скачать
                            </a>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="8">
                            <div class="empty-orders">
                                Заказов пока нет
                            </div>
                        </td>
                    </tr>

                @endforelse

                </tbody>

            </table>

        </div>

    </div>

</div>
