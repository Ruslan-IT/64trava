<?php

namespace App\Support;

use App\Models\HeroBanner;
use App\Services\HomeSeoSettingsService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Seo
{
    public static function siteName(): string
    {
        return (string) config('app.name');
    }

    public static function homeTitle(): string
    {
        return self::homeSetting('seo_title') ?: self::defaultHomeTitle();
    }

    public static function homeDescription(): string
    {
        return self::homeSetting('meta_description') ?: self::defaultHomeDescription();
    }

    public static function homeKeywords(): string
    {
        return self::homeSetting('meta_keywords');
    }

    public static function homeOgTitle(): string
    {
        return self::homeSetting('og_title') ?: self::homeTitle();
    }

    public static function homeOgDescription(): string
    {
        return self::homeSetting('og_description') ?: self::homeDescription();
    }

    public static function homeOgImagePath(): ?string
    {
        $path = self::homeSetting('og_image');

        return $path !== '' ? $path : null;
    }

    public static function homeOgImageAlt(): string
    {
        return self::homeSetting('og_image_alt') ?: self::homeOgTitle();
    }

    public static function defaultHomeTitle(): string
    {
        return self::siteName().' — интернет-магазин семян';
    }

    public static function defaultHomeDescription(): string
    {
        return self::siteName().' — интернет-магазин семян известных производителей. В каталоге собраны бренды и сорта, на сайте есть информация об оформлении заказа, доставке и оплате.';
    }

    private static function homeSetting(string $key): string
    {
        try {
            return app(HomeSeoSettingsService::class)->value($key);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function catalogDescription(?string $saved, string $subject): string
    {
        $saved = trim((string) $saved);

        if ($saved !== '') {
            return $saved;
        }

        return $subject.' — каталог семян в магазине '.self::siteName().'.';
    }

    public static function plainText(?string $value, int $limit = 180): string
    {
        $text = trim(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        if ($text === '') {
            return '';
        }

        return Str::limit($text, $limit, '…');
    }

    public static function absoluteUrl(?string $url): string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return url('/');
        }

        if (Str::startsWith($url, ['http://', 'https://'])) {
            return $url;
        }

        return url($url);
    }

    public static function shouldNoindex(): bool
    {
        $request = request();

        if ($request->routeIs([
            'cart.*',
            'checkout.*',
            'order.*',
        ])) {
            return true;
        }

        return $request->is([
            'cart',
            'cart/*',
            'checkout',
            'checkout/*',
            'order',
            'order/*',
            'admin',
            'admin/*',
            'livewire/*',
            'cart-2',
            'test-cart',
            'bonus-test',
            'clear-cart',
            'clear-cart-choice',
            'telegram-test',
            'debug-cart-session',
            'news-details',
            'product-details',
            'text',
            'product',
            'delivery-old',
        ]);
    }

    /**
     * @return array{url: string, width: int|null, height: int|null, alt: string, type: string|null}
     */
    public static function previewImage(?string $preferredPath = null, ?string $alt = null): array
    {
        $candidates = [];

        if (filled($preferredPath)) {
            $candidates[] = $preferredPath;
        }

        $hero = self::activeHeroPath();
        if ($hero !== null) {
            $candidates[] = $hero;
        }

        $candidates[] = 'images/hemp-seeds.jpg';

        foreach ($candidates as $candidate) {
            $meta = self::imageMeta($candidate, $alt);
            if ($meta !== null) {
                return $meta;
            }
        }

        return [
            'url' => '',
            'width' => null,
            'height' => null,
            'alt' => $alt ?: self::siteName(),
            'type' => null,
        ];
    }

    /**
     * @return array{url: string, width: int|null, height: int|null, alt: string, type: string|null}|null
     */
    public static function imageMeta(?string $path, ?string $alt = null): ?array
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return [
                'url' => $path,
                'width' => null,
                'height' => null,
                'alt' => $alt ?: self::siteName(),
                'type' => null,
            ];
        }

        $relative = ltrim(str_replace('\\', '/', $path), '/');
        $local = null;
        $url = null;

        if (is_file(public_path($relative))) {
            $local = public_path($relative);
            $url = asset($relative);
        } elseif (is_file(storage_path('app/public/'.$relative))) {
            $local = storage_path('app/public/'.$relative);
            $url = asset('storage/'.$relative);
        } elseif (Str::startsWith($relative, 'storage/') && is_file(public_path($relative))) {
            $local = public_path($relative);
            $url = asset($relative);
        }

        if ($local === null || $url === null) {
            return null;
        }

        $size = @getimagesize($local);

        return [
            'url' => $url,
            'width' => is_array($size) ? (int) $size[0] : null,
            'height' => is_array($size) ? (int) $size[1] : null,
            'alt' => $alt ?: self::siteName(),
            'type' => is_array($size) ? ($size['mime'] ?? null) : null,
        ];
    }

    public static function storagePath(?string $path): ?string
    {
        $path = trim((string) $path);

        if ($path === '') {
            return null;
        }

        return ltrim(str_replace('\\', '/', $path), '/');
    }

    private static function activeHeroPath(): ?string
    {
        try {
            if (! Schema::hasTable('hero_banners')) {
                return null;
            }

            $path = HeroBanner::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->value('desktop_image');
        } catch (\Throwable) {
            return null;
        }

        return filled($path) ? (string) $path : null;
    }
}
