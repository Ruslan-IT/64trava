<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Новый заказ</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f6f8; font-family: Arial, Helvetica, sans-serif; color: #333333;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f6f8; padding: 28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 640px; background-color: #ffffff; border-radius: 12px; overflow: hidden;">
                <tr>
                    <td style="padding: 28px 24px 12px;">
                        <div style="font-size: 13px; letter-spacing: 0.08em; text-transform: uppercase; color: #2f6b3a; font-weight: bold;">
                            {{ config('app.name') }} · менеджер
                        </div>
                        <h1 style="margin: 12px 0 0; font-size: 22px; line-height: 1.3; color: #222222;">
                            Новый заказ № {{ $payload['order_number'] ?? '' }}
                        </h1>
                        <div style="margin-top: 8px; font-size: 13px; color: #666666;">
                            {{ $payload['created_at'] ?? '' }}
                        </div>
                    </td>
                </tr>

                <tr>
                    <td style="padding: 8px 24px 24px; font-size: 14px; line-height: 1.55;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f7f9fb; border-radius: 8px; margin: 0 0 18px;">
                            <tr>
                                <td style="padding: 16px 18px;">
                                    <div><strong>Покупатель:</strong> {{ $payload['customer_name'] ?? '—' }}</div>
                                    <div><strong>Email:</strong> {{ $payload['customer_email'] ?? '—' }}</div>
                                    <div><strong>Телефон:</strong> {{ $payload['customer_phone'] ?: '—' }}</div>
                                    <div style="margin-top: 8px;">
                                        <strong>Страна:</strong> {{ $payload['country'] ?: '—' }}
                                    </div>
                                    <div><strong>Регион:</strong> {{ $payload['region'] ?: '—' }}</div>
                                    <div><strong>Город:</strong> {{ $payload['city_name'] ?: ($payload['city'] ?: '—') }}</div>
                                    @if(!empty($payload['address']))
                                        <div><strong>Адрес:</strong> {{ $payload['address'] }}</div>
                                    @endif
                                    <div style="margin-top: 8px;">
                                        <strong>Доставка:</strong> {{ $payload['delivery_method'] ?? '—' }}
                                    </div>
                                    @if(!empty($payload['comment']))
                                        <div style="margin-top: 8px;"><strong>Комментарий:</strong> {{ $payload['comment'] }}</div>
                                    @endif
                                </td>
                            </tr>
                        </table>

                        @foreach(($payload['extra_fields'] ?? []) as $extra)
                            @if(is_array($extra) && count($extra) >= 2)
                                <p style="margin: 0 0 6px;">
                                    <strong>{{ $extra[0] }}:</strong> {{ $extra[1] }}
                                </p>
                            @endif
                        @endforeach

                        @include('emails.partials.order-items', [
                            'items' => $payload['items'] ?? [],
                            'bonuses' => $payload['bonuses'] ?? [],
                        ])

                        @include('emails.partials.order-totals', ['payload' => $payload])

                        @include('emails.partials.payment-instructions', ['payload' => $payload])

                        @if(!empty($payload['admin_url']))
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top: 8px;">
                                <tr>
                                    <td style="background-color: #222222; border-radius: 6px;">
                                        <a href="{{ $payload['admin_url'] }}"
                                           style="display: inline-block; padding: 12px 18px; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: bold;">
                                            Открыть заказ в админке
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

</body>
</html>
