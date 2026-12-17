<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f7f9fb; border-radius: 8px; margin: 0 0 18px;">
    <tr>
        <td style="padding: 16px 18px; font-size: 14px; line-height: 1.6; color: #333333;">
            <div>Товары: {{ number_format((float) ($payload['subtotal'] ?? 0), 0, '.', ' ') }} ₽</div>
            @if(((float) ($payload['discount'] ?? 0)) > 0)
                <div>Скидка: −{{ number_format((float) $payload['discount'], 0, '.', ' ') }} ₽</div>
            @endif
            @if(((float) ($payload['delivery'] ?? 0)) > 0)
                <div>Доставка: {{ number_format((float) $payload['delivery'], 0, '.', ' ') }} ₽</div>
            @endif
            <div style="margin-top: 8px; font-size: 18px; font-weight: bold; color: #222222;">
                Итого: {{ number_format((float) ($payload['total'] ?? 0), 0, '.', ' ') }} ₽
            </div>
        </td>
    </tr>
</table>
