<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Заказ оформлен</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f6f8; font-family: Arial, Helvetica, sans-serif; color: #333333;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f6f8; padding: 28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden;">
                <tr>
                    <td style="padding: 28px 24px 12px; text-align: center;">
                        <div style="font-size: 13px; letter-spacing: 0.08em; text-transform: uppercase; color: #2f6b3a; font-weight: bold;">
                            64trava
                        </div>
                        <h1 style="margin: 14px 0 0; font-size: 22px; line-height: 1.3; color: #222222;">
                            Заказ успешно оформлен
                        </h1>
                    </td>
                </tr>

                <tr>
                    <td style="padding: 8px 24px 24px; font-size: 15px; line-height: 1.6;">
                        <p style="margin: 0 0 14px;">
                            Здравствуйте{{ !empty($payload['customer_name']) ? ', '.$payload['customer_name'] : '' }}!
                        </p>
                        <p style="margin: 0 0 18px;">
                            Мы получили ваш заказ и уже начали обработку. Ниже — детали заказа и инструкция по оплате.
                        </p>

                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f7f9fb; border-radius: 8px; margin: 0 0 18px;">
                            <tr>
                                <td style="padding: 16px 18px;">
                                    <div style="font-size: 12px; color: #777777;">Номер заказа</div>
                                    <div style="font-size: 20px; font-weight: bold; color: #222222;">№ {{ $payload['order_number'] ?? '' }}</div>
                                    <div style="margin-top: 8px; font-size: 13px; color: #666666;">
                                        {{ $payload['created_at'] ?? '' }}
                                    </div>
                                </td>
                            </tr>
                        </table>

                        @include('emails.partials.order-items', [
                            'items' => $payload['items'] ?? [],
                            'bonuses' => $payload['bonuses'] ?? [],
                        ])

                        @include('emails.partials.order-totals', ['payload' => $payload])

                        <p style="margin: 0 0 8px; font-size: 14px;">
                            <strong>Доставка:</strong> {{ $payload['delivery_method'] ?? '—' }}
                        </p>
                        @if(!empty($payload['city']))
                            <p style="margin: 0 0 18px; font-size: 14px;">
                                <strong>Адрес:</strong>
                                {{ $payload['city'] }}
                                @if(!empty($payload['address']))
                                    , {{ $payload['address'] }}
                                @endif
                            </p>
                        @endif

                        @include('emails.partials.payment-instructions', ['payload' => $payload])

                        <p style="margin: 0; font-size: 13px; color: #777777;">
                            Сохраните это письмо — в нём номер заказа и актуальная инструкция по оплате.
                        </p>
                    </td>
                </tr>

                <tr>
                    <td style="padding: 18px 24px; background-color: #f7f9fb; text-align: center; font-size: 12px; line-height: 1.5; color: #888888;">
                        Это автоматическое уведомление магазина 64trava.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

</body>
</html>
