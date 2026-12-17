@php
    /** @var list<array<string, mixed>> $items */
    /** @var list<array<string, mixed>> $bonuses */
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse; margin: 0 0 18px;">
    <tr>
        <td style="padding: 0 0 10px; font-size: 14px; font-weight: bold; color: #222222;">
            Состав заказа
        </td>
    </tr>
    @foreach($items as $item)
        <tr>
            <td style="padding: 10px 0; border-top: 1px solid #eef1f4; font-size: 14px; line-height: 1.5; color: #333333;">
                <div style="font-weight: bold;">
                    {{ $item['product_name'] ?? '' }}
                    @if(!empty($item['variant_name']))
                        — {{ $item['variant_name'] }}
                    @endif
                </div>
                @if(!empty($item['manufacturer']))
                    <div style="color: #777777; font-size: 13px;">{{ $item['manufacturer'] }}</div>
                @endif
                <div style="margin-top: 4px;">
                    {{ (int) ($item['quantity'] ?? 0) }} шт. × {{ number_format((float) ($item['price'] ?? 0), 0, '.', ' ') }} ₽
                    = {{ number_format((float) ($item['total'] ?? 0), 0, '.', ' ') }} ₽
                </div>
            </td>
        </tr>
    @endforeach

    @if(!empty($bonuses))
        <tr>
            <td style="padding: 12px 0 6px; border-top: 1px solid #eef1f4; font-size: 13px; font-weight: bold; color: #555555;">
                Бонусные семена
            </td>
        </tr>
        @foreach($bonuses as $bonus)
            <tr>
                <td style="padding: 4px 0; font-size: 13px; color: #555555;">
                    {{ $bonus['name'] ?? '' }}
                    @if(!empty($bonus['manufacturer'])) — {{ $bonus['manufacturer'] }}@endif
                    — {{ (int) ($bonus['quantity'] ?? 0) }} шт.
                </td>
            </tr>
        @endforeach
    @endif
</table>
