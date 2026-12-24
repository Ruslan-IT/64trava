<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class TelegramSettingsService
{
    public const CACHE_KEY = 'payment_gateway_settings.telegram';

    /**
     * @return array{manager_chat_id: string, import_user_ids: list<string>, stored: bool}
     */
    public function settings(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHour(), function (): array {
            $record = $this->record();
            $meta = is_array($record?->meta) ? $record->meta : [];

            $manager = array_key_exists('manager_chat_id', $meta)
                ? trim((string) $meta['manager_chat_id'])
                : trim((string) config('services.telegram.manager_chat_id'));

            $importRaw = array_key_exists('import_user_ids', $meta)
                ? $meta['import_user_ids']
                : config('services.telegram.import_user_ids');

            return [
                'manager_chat_id' => $manager,
                'import_user_ids' => $this->normalizeIds($importRaw),
                'stored' => $record !== null,
            ];
        });
    }

    public function managerChatId(): string
    {
        return $this->settings()['manager_chat_id'];
    }

    /**
     * @return list<string>
     */
    public function importUserIds(): array
    {
        return $this->settings()['import_user_ids'];
    }

    public function importUserIdsForForm(): string
    {
        return implode("\n", $this->importUserIds());
    }

    /**
     * @param  array{manager_chat_id?: mixed, import_user_ids?: mixed}  $input
     */
    public function update(array $input): void
    {
        $manager = trim((string) ($input['manager_chat_id'] ?? ''));
        $importIds = $this->normalizeIds($input['import_user_ids'] ?? '');

        if ($manager === '' || ! $this->isValidId($manager)) {
            throw ValidationException::withMessages([
                'manager_chat_id' => 'Укажите корректный Telegram ID чата менеджера.',
            ]);
        }

        foreach ($importIds as $id) {
            if (! $this->isValidId($id)) {
                throw ValidationException::withMessages([
                    'import_user_ids' => 'Список Telegram ID содержит недопустимое значение.',
                ]);
            }
        }

        $record = PaymentGatewaySetting::query()->firstOrNew([
            'gateway' => PaymentGatewaySetting::GATEWAY_TELEGRAM,
        ]);

        $record->is_enabled = true;
        $record->meta = [
            'manager_chat_id' => $manager,
            'import_user_ids' => implode(',', $importIds),
        ];
        $record->save();

        $this->forgetCache();
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function isValidId(string $id): bool
    {
        return preg_match('/^-?\d{1,20}$/', $id) === 1;
    }

    /**
     * @return list<string>
     */
    public function normalizeIds(mixed $value): array
    {
        if (is_array($value)) {
            $parts = $value;
        } else {
            $parts = preg_split('/[\s,;]+/', (string) $value) ?: [];
        }

        $ids = [];

        foreach ($parts as $part) {
            $id = trim((string) $part);

            if ($id === '' || in_array($id, $ids, true)) {
                continue;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    private function record(): ?PaymentGatewaySetting
    {
        return PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_TELEGRAM)
            ->first();
    }
}
