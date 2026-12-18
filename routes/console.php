<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('telegram:webhook-info', function () {
    /** @var \App\Services\TelegramService $telegram */
    $telegram = app(\App\Services\TelegramService::class);
    $result = $telegram->getWebhookInfo();
    $payload = json_decode($result['body'] ?? '', true);

    if (($payload['ok'] ?? false) !== true) {
        $this->error('Не удалось получить getWebhookInfo: '.($result['body'] ?? ''));

        return 1;
    }

    $info = $payload['result'] ?? [];
    $url = (string) ($info['url'] ?? '');
    $lastError = (string) ($info['last_error_message'] ?? '');
    $pending = (int) ($info['pending_update_count'] ?? 0);

    $this->line('url: '.($url !== '' ? $url : '(не задан)'));
    $this->line('pending_update_count: '.$pending);
    $this->line('last_error_message: '.($lastError !== '' ? $lastError : '(нет)'));
    $this->line('allowed_updates: '.json_encode($info['allowed_updates'] ?? [], JSON_UNESCAPED_UNICODE));

    $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
    $hookHost = $url !== '' ? parse_url($url, PHP_URL_HOST) : null;

    if ($url === '') {
        $this->warn('Webhook не настроен: callback_query от кнопок не будет доставлен.');
    } elseif (is_string($appHost) && is_string($hookHost) && strcasecmp($appHost, $hookHost) !== 0) {
        $this->warn("Webhook указывает на {$hookHost}, а APP_URL на {$appHost}. Кнопки оплаты обрабатывает другой хост.");
    }

    if ($lastError !== '' && str_contains(mb_strtolower($lastError), '404')) {
        $this->error('Telegram получает 404 на webhook URL — нажатия кнопок не доходят до приложения.');
    }

    return 0;
})->purpose('Show Telegram bot webhook URL and last delivery errors');

Schedule::command('queue:work --stop-when-empty --timeout=7200')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('crypto:expire-invoices')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('crypto:detect-incoming btc')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('crypto:detect-incoming usdt')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

