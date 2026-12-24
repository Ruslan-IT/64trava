<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageHomeSeoSettings;
use App\Models\Brand;
use App\Models\Category;
use App\Models\News;
use App\Models\PaymentGatewaySetting;
use App\Models\Product;
use App\Models\User;
use App\Services\HomeSeoSettingsService;
use App\Support\Seo;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class HomeSeoSettingsTest extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = parent::createApplication();

        $mysql = $app['config']->get('database.connections.mysql');
        $mysql['url'] = null;
        $mysql['host'] = 'MySQL-8.0';
        $mysql['port'] = '3306';
        $mysql['database'] = '64trava_testing';
        $mysql['username'] = 'root';
        $mysql['password'] = '';

        $app['config']->set('database.connections.mysql', $mysql);
        $app['config']->set('database.default', 'mysql');

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');

        PaymentGatewaySetting::query()
            ->where('gateway', PaymentGatewaySetting::GATEWAY_HOME_SEO)
            ->delete();
    }

    public function test_admin_page_shows_homepage_seo_fields(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageHomeSeoSettings::class)
            ->assertSee('SEO главной страницы')
            ->assertSee('SEO Title')
            ->assertSee('Meta Description')
            ->assertSee('Meta Keywords')
            ->assertSee('Open Graph Title')
            ->assertSee('Open Graph Description')
            ->assertSee('Open Graph Image')
            ->assertSee('Open Graph Image Alt');
    }

    public function test_saved_homepage_seo_values_appear_only_on_the_home_page(): void
    {
        $this->actingAs(User::factory()->create());

        $category = Category::query()->create([
            'name' => 'Home SEO Category',
            'slug' => 'home-seo-category',
            'seo_title' => 'Category Own Title',
            'seo_description' => 'Category own description',
        ]);
        $brand = Brand::query()->create([
            'name' => 'Home SEO Brand',
            'slug' => 'home-seo-brand',
            'seo_title' => 'Brand Own Title',
            'seo_description' => 'Brand own description',
        ]);
        $product = Product::query()->create([
            'name' => 'Home SEO Product',
            'price' => 1200,
            'seed_type' => 'F',
            'is_visible' => true,
            'brand_id' => $brand->id,
            'seo_title' => 'Product Own Title',
            'seo_description' => 'Product own description',
        ]);
        $news = News::query()->create([
            'title' => 'Home SEO News',
            'slug' => 'home-seo-news',
            'excerpt' => 'News own excerpt',
            'content' => 'News content',
            'is_published' => true,
            'published_at' => now(),
            'seo_title' => 'News Own Title',
            'seo_description' => 'News own description',
        ]);

        $categoryHtml = $this->get(route('catalog.category', $category->slug))->assertOk()->getContent();
        $brandHtml = $this->get(route('catalog.brand', $brand->slug))->assertOk()->getContent();
        $productHtml = $this->get(route('product.show', $product->slug))->assertOk()->getContent();
        $newsHtml = $this->get(route('news.show', $news))->assertOk()->getContent();

        Livewire::test(ManageHomeSeoSettings::class)
            ->fillForm([
                'seo_title' => 'Главная SEO Title',
                'meta_description' => 'Описание главной из настроек',
                'meta_keywords' => 'семена, магазин',
                'og_title' => 'OG заголовок главной',
                'og_description' => 'OG описание главной',
                'og_image_alt' => 'Превью магазина',
            ])
            ->call('save')
            ->assertHasNoErrors();

        $home = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($home, '<title>'));
        $this->assertSame(1, substr_count($home, '<meta name="description"'));
        $this->assertSame(1, substr_count($home, 'property="og:title"'));
        $this->assertStringContainsString('<title>Главная SEO Title</title>', $home);
        $this->assertStringContainsString('<meta name="description" content="Описание главной из настроек">', $home);
        $this->assertStringContainsString('<meta name="keywords" content="семена, магазин">', $home);
        $this->assertStringContainsString('<meta property="og:title" content="OG заголовок главной">', $home);
        $this->assertStringContainsString('<meta property="og:description" content="OG описание главной">', $home);
        $this->assertStringContainsString('<meta name="twitter:title" content="OG заголовок главной">', $home);
        $this->assertStringContainsString('<meta name="twitter:description" content="OG описание главной">', $home);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'">', $home);
        $this->assertStringContainsString('<meta property="og:url" content="'.route('home').'">', $home);

        $this->assertSame($this->seoFingerprint($categoryHtml), $this->seoFingerprint($this->get(route('catalog.category', $category->slug))->getContent()));
        $this->assertSame($this->seoFingerprint($brandHtml), $this->seoFingerprint($this->get(route('catalog.brand', $brand->slug))->getContent()));
        $this->assertSame($this->seoFingerprint($productHtml), $this->seoFingerprint($this->get(route('product.show', $product->slug))->getContent()));
        $this->assertSame($this->seoFingerprint($newsHtml), $this->seoFingerprint($this->get(route('news.show', $news))->getContent()));
        $this->assertStringContainsString('Category Own Title', $categoryHtml);
        $this->assertStringContainsString('Product Own Title', $productHtml);
    }

    public function test_empty_homepage_seo_fields_keep_fallback_values(): void
    {
        app(HomeSeoSettingsService::class)->update([
            'seo_title' => 'Временный title',
            'meta_description' => 'Временное описание',
            'og_title' => 'Временный OG',
            'og_description' => 'Временное OG описание',
        ]);

        app(HomeSeoSettingsService::class)->update([
            'seo_title' => '',
            'meta_description' => '',
            'meta_keywords' => '',
            'og_title' => '',
            'og_description' => '',
            'og_image_alt' => '',
        ]);

        $home = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>'.Seo::defaultHomeTitle().'</title>', $home);
        $this->assertStringContainsString('<meta name="description" content="'.Seo::defaultHomeDescription().'">', $home);
        $this->assertStringContainsString('<meta property="og:title" content="'.Seo::defaultHomeTitle().'">', $home);
        $this->assertStringContainsString('<meta property="og:description" content="'.Seo::defaultHomeDescription().'">', $home);
        $this->assertStringNotContainsString('name="keywords"', $home);
    }

    public function test_uploaded_og_image_is_kept_when_other_settings_are_saved_again(): void
    {
        $this->actingAs(User::factory()->create());

        $upload = UploadedFile::fake()->image('home-og.jpg', 1200, 630);

        Livewire::test(ManageHomeSeoSettings::class)
            ->fillForm([
                'seo_title' => 'Title with image',
                'og_image' => $upload,
                'og_image_alt' => 'Новое превью',
            ])
            ->call('save')
            ->assertHasNoErrors();

        $stored = app(HomeSeoSettingsService::class)->value('og_image');
        $this->assertNotSame('', $stored);
        $this->assertTrue(Storage::disk('public')->exists($stored));

        Livewire::test(ManageHomeSeoSettings::class)
            ->fillForm([
                'seo_title' => 'Title after second save',
                'meta_description' => 'Описание после повторного сохранения',
            ])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($stored, app(HomeSeoSettingsService::class)->value('og_image'));

        $home = $this->get(route('home'))->assertOk()->getContent();
        $imageUrl = Seo::imageMeta($stored, 'Новое превью')['url'] ?? '';

        $this->assertNotSame('', $imageUrl);
        $this->assertStringStartsWith('http', $imageUrl);
        $this->assertStringContainsString('<meta property="og:image" content="'.$imageUrl.'">', $home);
        $this->assertStringContainsString('<meta name="twitter:image" content="'.$imageUrl.'">', $home);
        $this->assertStringContainsString('<meta property="og:image:alt" content="Новое превью">', $home);
        $this->assertStringContainsString('<title>Title after second save</title>', $home);

        Storage::disk('public')->delete($stored);
    }

    private function seoFingerprint(string $html): string
    {
        preg_match('/<title>.*?<\/title>/s', $html, $title);
        preg_match('/<meta name="description" content=".*?">/s', $html, $description);
        preg_match('/<meta property="og:title" content=".*?">/s', $html, $ogTitle);
        preg_match('/<link rel="canonical" href=".*?">/s', $html, $canonical);

        return implode("\n", [
            $title[0] ?? '',
            $description[0] ?? '',
            $ogTitle[0] ?? '',
            $canonical[0] ?? '',
        ]);
    }
}
