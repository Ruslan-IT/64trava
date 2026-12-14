@extends('layouts.app')

@section('title', 'Криптооплата заказа '.$payment->order_number.' | Dutch Seeds')

@section('content')

    @php
        $currency = strtoupper((string) $payment->pay_currency);
        $networkRaw = (string) data_get($payment->payment_details, 'network', '');
        $networkLabel = $currency === 'USDT'
            ? 'TRON (TRC-20)'
            : ($networkRaw !== '' ? $networkRaw : 'Bitcoin');
        $walletAddress = (string) data_get($payment->payment_details, 'wallet_address', '');
        $amountLabel = (string) $payment->pay_amount;
        $isPaid = $payment->status === \App\Support\OrderPaymentStatus::PAID;
        $isRejected = $payment->status === \App\Support\OrderPaymentStatus::REJECTED;
        $isPending = ! $isPaid && ! $isRejected;
        $currencyTitle = $currency === 'USDT' ? 'USDT' : 'Bitcoin (BTC)';
    @endphp

    <div class="container">
        <div class="checkout__title">
            <h1>Оплата криптовалютой</h1>
        </div>

        <section class="checkout-section order-payment order-crypto-payment">
            <h2 class="section-title">Заказ {{ $payment->order_number }}</h2>

            <div class="order-payment__summary">
                <p class="order-payment__row">
                    <span>Валюта</span>
                    <strong>{{ $currencyTitle }}</strong>
                </p>
                <p class="order-payment__row">
                    <span>Сеть</span>
                    <strong>{{ $networkLabel }}</strong>
                </p>
                <p class="order-payment__row">
                    <span>Сумма к оплате</span>
                    <strong class="order-crypto-payment__amount">{{ $amountLabel }} {{ $currency }}</strong>
                </p>
                <p class="order-payment__row">
                    <span>Статус</span>
                    <strong id="crypto-payment-status-label">{{ $payment->statusLabel() }}</strong>
                </p>
            </div>

            <p class="order-crypto-payment__note">
                Сумма в криптовалюте рассчитана по текущему курсу на момент создания счёта.
            </p>

            <div
                id="crypto-payment-status-box"
                class="order-payment__notice
                    @if($isPaid) order-payment__notice--success
                    @elseif($isRejected) order-payment__notice--error
                    @endif"
                @if($isPending) style="display:none" @endif
            >
                <span id="crypto-payment-status-text">
                    @if($isPaid)
                        Оплата принята. Спасибо за заказ!
                    @elseif($isRejected)
                        Оплата отклонена@if(filled($payment->rejection_reason)): {{ $payment->rejection_reason }}@endif
                    @endif
                </span>
            </div>

            @if($isPending)
                <div class="order-payment__notice" id="crypto-payment-pending-box">
                    Ожидание оплаты. После перевода дождитесь подтверждения менеджером.
                </div>
            @endif

            <div class="order-crypto-payment__card">
                <h3 class="order-payment__subtitle">Реквизиты для перевода</h3>

                @if($currency === 'USDT')
                    <p class="checkout-note">
                        Переводите USDT <strong>только в сети TRC-20 (TRON)</strong>. Перевод в другой сети может привести к потере средств.
                    </p>
                @else
                    <p class="checkout-note">
                        Переводите BTC в сети <strong>Bitcoin</strong>. Укажите точную сумму со страницы оплаты.
                    </p>
                @endif

                @if($qrDataUri !== '')
                    <div class="order-crypto-payment__qr">
                        <img
                            src="{{ $qrDataUri }}"
                            alt="QR-код для оплаты {{ $currency }}"
                            width="220"
                            height="220"
                        >
                    </div>
                @endif

                <p class="order-crypto-payment__address-label">Адрес кошелька</p>
                <div class="order-crypto-payment__address-row">
                    <code id="crypto-wallet-address" class="order-crypto-payment__address">{{ $walletAddress }}</code>
                    <button
                        type="button"
                        class="checkout-button order-crypto-payment__copy"
                        id="crypto-copy-address"
                        data-address="{{ $walletAddress }}"
                    >
                        Скопировать адрес
                    </button>
                </div>
                <p class="order-crypto-payment__copy-feedback" id="crypto-copy-feedback" hidden>Адрес скопирован</p>

                <ol class="order-crypto-payment__steps">
                    <li>Откройте кошелёк, поддерживающий сеть {{ $networkLabel }}.</li>
                    <li>Скопируйте адрес или отсканируйте QR-код.</li>
                    <li>Отправьте точную сумму <strong>{{ $amountLabel }} {{ $currency }}</strong>.</li>
                    <li>Дождитесь подтверждения оплаты менеджером — статус обновится на этой странице.</li>
                </ol>
            </div>
        </section>
    </div>

    <script>
        (function () {
            const copyButton = document.getElementById('crypto-copy-address');
            const feedback = document.getElementById('crypto-copy-feedback');
            const address = copyButton ? (copyButton.getAttribute('data-address') || '') : '';

            function showCopied() {
                if (!feedback) {
                    return;
                }
                feedback.hidden = false;
                window.setTimeout(function () {
                    feedback.hidden = true;
                }, 2500);
            }

            function fallbackCopy(text) {
                const area = document.createElement('textarea');
                area.value = text;
                area.setAttribute('readonly', '');
                area.style.position = 'absolute';
                area.style.left = '-9999px';
                document.body.appendChild(area);
                area.select();
                try {
                    document.execCommand('copy');
                    showCopied();
                } catch (e) {}
                document.body.removeChild(area);
            }

            copyButton?.addEventListener('click', function () {
                if (!address) {
                    return;
                }
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(address).then(showCopied).catch(function () {
                        fallbackCopy(address);
                    });
                    return;
                }
                fallbackCopy(address);
            });

            const statusUrl = @json($statusPollUrl);
            const statusLabel = document.getElementById('crypto-payment-status-label');
            const statusBox = document.getElementById('crypto-payment-status-box');
            const statusText = document.getElementById('crypto-payment-status-text');
            const pendingBox = document.getElementById('crypto-payment-pending-box');
            let stopped = @json(! $isPending);

            function applyStatus(data) {
                if (!data || !statusLabel) {
                    return;
                }
                statusLabel.textContent = data.status_label || '';
                if (data.is_paid || data.is_rejected) {
                    stopped = true;
                    if (pendingBox) {
                        pendingBox.style.display = 'none';
                    }
                    if (statusBox && statusText) {
                        statusBox.style.display = '';
                        statusBox.classList.remove('order-payment__notice--success', 'order-payment__notice--error');
                        if (data.is_paid) {
                            statusBox.classList.add('order-payment__notice--success');
                            statusText.textContent = 'Оплата принята. Спасибо за заказ!';
                        } else {
                            statusBox.classList.add('order-payment__notice--error');
                            statusText.textContent = data.rejection_reason
                                ? ('Оплата отклонена: ' + data.rejection_reason)
                                : 'Оплата отклонена';
                        }
                    }
                }
            }

            function pollStatus() {
                if (stopped) {
                    return;
                }
                fetch(statusUrl, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                })
                    .then(function (response) { return response.ok ? response.json() : null; })
                    .then(applyStatus)
                    .catch(function () {});
            }

            if (!stopped) {
                window.setInterval(pollStatus, 10000);
            }
        })();
    </script>

@endsection
