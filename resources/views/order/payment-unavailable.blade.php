@extends('layouts.app')

@section('title', 'Оплата временно недоступна | '.config('app.name'))
@section('robots', 'noindex, nofollow')

@section('content')
    <div class="container">
        <div class="checkout__title">
            <h1>Заказ принят, оплата не создана</h1>
        </div>

        <section class="checkout-section order-payment">
            <p class="order-payment__notice order-payment__notice--error">
                {{ $message }}
            </p>

            <div class="order-payment__summary">
                <p class="order-payment__row">
                    <span>Номер заказа</span>
                    <strong>{{ $orderNumber }}</strong>
                </p>
            </div>

            @if(! empty($canRetryFlowPay))
                <form method="POST" action="{{ route('order.flowpay.retry') }}" class="order-payment__actions">
                    @csrf
                    <button type="submit" class="btn btn-primary">
                        Повторить создание оплаты FlowPay
                    </button>
                </form>
            @endif

            <p class="checkout-note">
                Данные заказа сохранены. Оплата ещё не подтверждена.
                Если повтор не помогает — свяжитесь с менеджером и сообщите номер заказа.
            </p>
        </section>
    </div>
@endsection
