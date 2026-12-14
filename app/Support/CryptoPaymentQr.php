<?php

namespace App\Support;

use App\Models\OrderPayment;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class CryptoPaymentQr
{
    /**
     * Build payment payload for QR encoding from a frozen invoice.
     */
    public static function payload(OrderPayment $payment): string
    {
        $address = trim((string) data_get($payment->payment_details, 'wallet_address', ''));
        $amount = trim((string) $payment->pay_amount);
        $currency = strtoupper((string) $payment->pay_currency);

        if ($address === '') {
            return '';
        }

        if ($currency === 'BTC') {
            $uri = 'bitcoin:'.$address;

            if ($amount !== '' && (float) $amount > 0) {
                $uri .= '?amount='.rawurlencode($amount);
            }

            return $uri;
        }

        // USDT TRC-20: use the TRON address; amount is shown on the page.
        return $address;
    }

    /**
     * Data URI (SVG) for an inline QR image. Empty string if generation fails.
     */
    public static function dataUri(OrderPayment $payment): string
    {
        $payload = self::payload($payment);

        if ($payload === '') {
            return '';
        }

        try {
            $options = new QROptions([
                'outputType' => QRCode::OUTPUT_MARKUP_SVG,
                'eccLevel' => QRCode::ECC_M,
                'scale' => 5,
                'imageBase64' => true,
            ]);

            return (new QRCode($options))->render($payload);
        } catch (\Throwable) {
            return '';
        }
    }
}
