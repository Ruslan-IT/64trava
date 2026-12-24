<?php

namespace App\Services;

use App\Models\PaymentGatewaySetting;
use Illuminate\Support\Facades\Schema;

class HomeSeoSettingsService
{
    /**
     * @return array{seo_title: string, meta_description: string, meta_keywords: string, og_title: string, og_description: string, og_image: string, og_image_alt: string}
     */
    public function stored(): array
    {
        $empty = [
            'seo_title' => '',
            'meta_description' => '',
            'meta_keywords' => '',
            'og_title' => '',
            'og_description' => '',
            'og_image' => '',
            'og_image_alt' => '',
        ];

        try {
            if (! Schema::hasTable('payment_gateway_settings')) {
                return $empty;
            }

            $record = PaymentGatewaySetting::query()
                ->where('gateway', PaymentGatewaySetting::GATEWAY_HOME_SEO)
                ->first();
        } catch (\Throwable) {
            return $empty;
        }

        $meta = is_array($record?->meta) ? $record->meta : [];

        foreach ($empty as $key => $value) {
            $empty[$key] = trim((string) ($meta[$key] ?? ''));
        }

        return $empty;
    }

    public function value(string $key): string
    {
        return $this->stored()[$key] ?? '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(array $input): void
    {
        $current = $this->stored();
        $image = $input['og_image'] ?? null;

        if (is_array($image)) {
            $image = $image[0] ?? null;
        }

        $image = trim((string) $image);

        if (($input['remove_og_image'] ?? false) === true) {
            $image = '';
        } elseif ($image === '' && $current['og_image'] !== '') {
            // Saving other fields must not drop the current preview image.
            $image = $current['og_image'];
        }

        $record = PaymentGatewaySetting::query()->firstOrNew([
            'gateway' => PaymentGatewaySetting::GATEWAY_HOME_SEO,
        ]);

        $record->is_enabled = true;
        $record->meta = [
            'seo_title' => trim((string) ($input['seo_title'] ?? '')),
            'meta_description' => trim((string) ($input['meta_description'] ?? '')),
            'meta_keywords' => trim((string) ($input['meta_keywords'] ?? '')),
            'og_title' => trim((string) ($input['og_title'] ?? '')),
            'og_description' => trim((string) ($input['og_description'] ?? '')),
            'og_image' => $image,
            'og_image_alt' => trim((string) ($input['og_image_alt'] ?? '')),
        ];
        $record->save();
    }
}
