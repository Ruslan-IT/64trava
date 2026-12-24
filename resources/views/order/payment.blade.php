@extends('layouts.app')

@section('title', 'Оплата заказа '.$payment->order_number.' | '.config('app.name'))
@section('robots', 'noindex, nofollow')

@section('content')

    <div class="container">
        <div class="checkout__title">
            <h1>Оплата заказа</h1>
        </div>

        <section class="checkout-section order-payment">
            <h2 class="section-title">Заказ {{ $payment->order_number }}</h2>

            <div class="order-payment__summary">
                <p class="order-payment__row">
                    <span>Сумма к оплате</span>
                    <strong>{{ number_format((float) $payment->amount, 0, ',', ' ') }} ₽</strong>
                </p>
                <p class="order-payment__row">
                    <span>Способ оплаты</span>
                    <strong>{{ $payment->payment_details['method_name'] ?? 'Перевод на карту / СБП' }}</strong>
                </p>
                <p class="order-payment__row">
                    <span>Статус</span>
                    <strong>{{ $payment->statusLabel() }}</strong>
                </p>
            </div>

            @if(session('payment_status'))
                <div class="order-payment__notice">
                    {{ session('payment_status') }}
                </div>
            @endif

            @if($payment->status === \App\Support\OrderPaymentStatus::REJECTED && filled($payment->rejection_reason))
                <div class="order-payment__notice order-payment__notice--error">
                    Оплата отклонена: {{ $payment->rejection_reason }}
                </div>
            @endif

            @if($payment->status === \App\Support\OrderPaymentStatus::PAID)
                <div class="order-payment__notice order-payment__notice--success">
                    Оплата подтверждена. Спасибо за заказ!
                </div>
            @elseif($payment->status === \App\Support\OrderPaymentStatus::REVIEW)
                <div class="order-payment__notice">
                    Чек получен и ожидает проверки администратором.
                </div>
            @endif

            @php $requisites = $payment->visibleRequisites(); @endphp

            @if($requisites !== [])
                <div class="order-payment__requisites">
                    <h3 class="order-payment__subtitle">Реквизиты для перевода</h3>

                    @foreach($requisites as $label => $value)
                        <p class="order-payment__requisite">
                            <span>{{ $label }}</span>
                            <strong>{{ $value }}</strong>
                        </p>
                    @endforeach
                </div>
            @endif

            @if($payment->allowsReceiptUpload())
                <form
                    class="order-payment__form"
                    method="POST"
                    action="{{ route('order.payment.upload', ['orderNumber' => $payment->order_number]) }}"
                    enctype="multipart/form-data"
                >
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <h3 class="order-payment__subtitle">Загрузка чека</h3>
                    <p class="checkout-note">
                        Прикрепите подтверждение перевода: JPG, JPEG, PNG или PDF, до 5 МБ.
                    </p>

                    <div class="form-field order-payment__file-field">
                        <span class="order-payment__file-caption">Файл чека</span>

                        <label class="order-payment__file-picker" for="receipt">
                            <input
                                type="file"
                                id="receipt"
                                class="order-payment__file-input"
                                name="receipt"
                                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                required
                            >
                            <span class="order-payment__file-button">Выбрать файл</span>
                            <span id="receipt-file-name" class="order-payment__file-name">Файл не выбран</span>
                        </label>

                        @error('receipt')
                        <div class="checkout-error">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="checkout-button order-payment__submit">
                        Отправить чек
                    </button>
                </form>
            @endif
        </section>
    </div>

    <script>
        document.getElementById('receipt')?.addEventListener('change', function () {
            const label = document.getElementById('receipt-file-name');
            if (!label) {
                return;
            }

            label.textContent = this.files && this.files[0]
                ? this.files[0].name
                : 'Файл не выбран';
        });
    </script>

@endsection
