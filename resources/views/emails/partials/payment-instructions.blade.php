@php
    $payment = $payload['payment'] ?? [];
@endphp

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5ebe6; border-radius: 8px; margin: 0 0 18px;">
    <tr>
        <td style="padding: 16px 18px;">
            <div style="font-size: 15px; font-weight: bold; color: #222222; margin-bottom: 6px;">
                {{ $payment['headline'] ?? ('Оплата: '.($payment['payment_method_name'] ?? '')) }}
            </div>
            <div style="font-size: 13px; color: #666666; margin-bottom: 12px;">
                Статус: {{ $payment['payment_status_label'] ?? ($payload['payment_status_label'] ?? '') }}
            </div>

            @foreach(($payment['fields'] ?? []) as $field)
                <div style="margin: 0 0 10px;">
                    <div style="font-size: 12px; color: #888888; text-transform: uppercase;">{{ $field['label'] ?? '' }}</div>
                    <div style="font-size: 15px; color: #222222; word-break: break-all; {{ !empty($field['mono']) ? 'font-family: Consolas, Monaco, monospace;' : '' }}">
                        {{ $field['value'] ?? '' }}
                    </div>
                </div>
            @endforeach

            @foreach(($payment['steps'] ?? []) as $step)
                <p style="margin: 0 0 8px; font-size: 14px; line-height: 1.5; color: #333333;">
                    {{ $step }}
                </p>
            @endforeach

            @foreach(($payment['notes'] ?? []) as $note)
                <p style="margin: 10px 0 0; font-size: 13px; line-height: 1.45; color: #9A4836;">
                    {{ $note }}
                </p>
            @endforeach

            @if(!empty($payment['action_url']))
                <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top: 16px;">
                    <tr>
                        <td style="background-color: #2f6b3a; border-radius: 6px;">
                            <a href="{{ $payment['action_url'] }}"
                               style="display: inline-block; padding: 12px 18px; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: bold;">
                                {{ $payment['action_label'] ?? 'Открыть страницу оплаты' }}
                            </a>
                        </td>
                    </tr>
                </table>
                <p style="margin: 10px 0 0; font-size: 12px; color: #888888; word-break: break-all;">
                    {{ $payment['action_url'] }}
                </p>
            @endif
        </td>
    </tr>
</table>
