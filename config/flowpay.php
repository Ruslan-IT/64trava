<?php

/**
 * Non-secret defaults. API credentials and runtime enablement
 * live in payment_gateway_settings via FlowPaySettingsService.
 */
return [
    'default_base_url' => 'https://flowpay.network',
    'default_charge_currency' => 'USD',
    'default_timeout' => 20,
];
