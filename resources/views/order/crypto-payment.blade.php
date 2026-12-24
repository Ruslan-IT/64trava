@extends('layouts.app')

@section('title', 'Криптооплата заказа '.$payment->order_number.' | '.config('app.name'))
@section('robots', 'noindex, nofollow')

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
        $isExpired = $payment->status === \App\Support\OrderPaymentStatus::EXPIRED;
        $isPending = ! $isPaid && ! $isRejected && ! $isExpired;
        $currencyTitle = $currency === 'USDT' ? 'USDT' : 'Bitcoin (BTC)';
    @endphp

    <div class="order-crypto-page">
        <div class="container order-crypto-page__container">
            <section class="order-crypto-shell order-payment order-crypto-payment">
                <header class="order-crypto-shell__header">
                    <h1 class="order-crypto-shell__title">Оплата криптовалютой</h1>
                    <p class="order-crypto-shell__order">
                        Заказ <strong>{{ $payment->order_number }}</strong>
                    </p>
                </header>

                <div class="order-crypto-shell__status-row">
                    <span class="order-crypto-shell__status-caption">Статус оплаты</span>
                    <strong
                        id="crypto-payment-status-label"
                        class="order-crypto-shell__status-value
                            @if($isPaid) is-success
                            @elseif($isRejected) is-error
                            @else is-pending
                            @endif"
                    >{{ $payment->statusLabel() }}</strong>
                </div>

                <div
                    id="crypto-payment-status-box"
                    class="order-payment__notice order-crypto-shell__notice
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
                        @elseif($isExpired)
                            Срок счёта истёк. Если перевод уже отправлен, дождитесь решения менеджера.
                        @endif
                    </span>
                </div>

                @if($isPending)
                    <div class="order-payment__notice order-crypto-shell__notice order-crypto-shell__notice--pending" id="crypto-payment-pending-box">
                        Ожидание оплаты. После перевода дождитесь подтверждения менеджером.
                    </div>
                @elseif($isExpired)
                    <div class="order-payment__notice order-crypto-shell__notice" id="crypto-payment-expired-box">
                        Срок счёта истёк. Если перевод уже отправлен, дождитесь решения менеджера.
                    </div>
                @endif

                <div class="order-crypto-shell__asset">
                    <div class="order-crypto-shell__asset-meta">
                        <span class="order-crypto-shell__asset-label">Валюта и сеть</span>
                        <p class="order-crypto-shell__asset-name">{{ $currencyTitle }}</p>
                        <p class="order-crypto-shell__asset-network">Сеть: {{ $networkLabel }}</p>
                    </div>
                    <div class="order-crypto-shell__amount-block">
                        <span class="order-crypto-shell__asset-label">Сумма к оплате</span>
                        <p class="order-crypto-payment__amount order-crypto-shell__amount">
                            {{ $amountLabel }} <span>{{ $currency }}</span>
                        </p>
                    </div>
                </div>

                <p class="order-crypto-payment__note">
                    Сумма в криптовалюте рассчитана по текущему курсу на момент создания счёта.
                    @if($payment->expires_at)
                        Счёт действует до {{ $payment->expires_at->format('d.m.Y H:i') }}.
                    @endif
                </p>

                <div class="order-crypto-payment__card">
                    <h2 class="order-payment__subtitle order-crypto-shell__block-title">Реквизиты для перевода</h2>

                    @if($currency === 'USDT')
                        <p class="checkout-note order-crypto-shell__warn">
                            Переводите USDT <strong>только в сети TRC-20 (TRON)</strong>. Перевод в другой сети может привести к потере средств.
                        </p>
                    @else
                        <p class="checkout-note order-crypto-shell__warn">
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
                statusLabel.classList.remove('is-success', 'is-error', 'is-pending');
                if (data.is_paid) {
                    statusLabel.classList.add('is-success');
                } else if (data.is_rejected) {
                    statusLabel.classList.add('is-error');
                } else {
                    statusLabel.classList.add('is-pending');
                }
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
