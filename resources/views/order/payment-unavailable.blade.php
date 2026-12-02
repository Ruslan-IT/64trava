@extends('layouts.app')

@section('title', 'Оплата временно недоступна | Dutch Seeds')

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

            <p class="checkout-note">
                Данные заказа сохранены. Свяжитесь с менеджером и сообщите номер заказа —
                мы поможем завершить оплату.
            </p>
        </section>
    </div>
@endsection
