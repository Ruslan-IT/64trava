<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оплата заказа не подтверждена</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f6f8; font-family: Arial, Helvetica, sans-serif; color: #333333;">

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f4f6f8; padding: 35px 15px;">
    <tr>
        <td align="center">

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; background-color: #ffffff; border-radius: 12px; overflow: hidden;">

                <tr>
                    <td align="center" style="padding: 35px 25px 20px;">
                        <div style="width: 64px; height: 64px; line-height: 64px; border-radius: 50%; background-color: #fff0ed; color: #d94b3d; font-size: 34px; font-weight: bold;">
                            !
                        </div>

                        <h1 style="margin: 22px 0 0; font-size: 24px; line-height: 1.3; color: #222222;">
                            Оплата не подтверждена
                        </h1>
                    </td>
                </tr>

                <tr>
                    <td style="padding: 10px 30px 30px; font-size: 16px; line-height: 1.6;">

                        <p style="margin: 0 0 18px;">
                            Здравствуйте!
                        </p>

                        <p style="margin: 0 0 22px;">
                            К сожалению, мы не смогли подтвердить оплату вашего заказа.
                        </p>

                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f7f9fb; border-radius: 8px;">
                            <tr>
                                <td style="padding: 18px 20px;">
                                    <div style="font-size: 13px; color: #777777; margin-bottom: 6px;">
                                        Номер заказа
                                    </div>

                                    <div style="font-size: 20px; font-weight: bold; color: #222222;">
                                        № {{ $orderNumber }}
                                    </div>
                                </td>
                            </tr>
                        </table>

                        @if(!empty($reason))
                            <div style="margin-top: 22px; padding: 16px 18px; background-color: #fff8f6; border-left: 3px solid #d94b3d; border-radius: 5px;">
                                <div style="font-size: 13px; color: #888888; margin-bottom: 6px;">
                                    Причина отклонения
                                </div>

                                <div style="color: #444444;">
                                    {{ $reason }}
                                </div>
                            </div>
                        @endif

                        <p style="margin: 22px 0 0;">
                            Если у вас возникли вопросы, пожалуйста, свяжитесь с нами.
                        </p>

                    </td>
                </tr>

                <tr>
                    <td style="padding: 22px 30px; background-color: #f7f9fb; text-align: center; font-size: 13px; line-height: 1.5; color: #888888;">
                        Это автоматическое уведомление магазина {{ config('app.name') }}. Пожалуйста, не отвечайте на это письмо.
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>

