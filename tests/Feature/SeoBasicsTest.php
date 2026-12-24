<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\News;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SeoBasicsTest extends TestCase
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

        \App\Models\PaymentGatewaySetting::query()
            ->where('gateway', \App\Models\PaymentGatewaySetting::GATEWAY_HOME_SEO)
            ->delete();
    }

    public function test_home_page_has_unique_seo_tags_and_schema(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<title>'));
        $this->assertSame(1, substr_count($html, '<meta name="description"'));
        $this->assertSame(1, substr_count($html, 'rel="canonical"'));
        $this->assertSame(1, substr_count($html, 'property="og:image"'));
        $this->assertStringContainsString('<title>'.\App\Support\Seo::homeTitle().'</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="'.\App\Support\Seo::homeDescription().'">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'">', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('name="twitter:card" content="summary_large_image"', $html);
        $this->assertStringContainsString('"@type":"Store"', $html);
        $this->assertStringContainsString('"@type":"WebSite"', $html);
        $this->assertStringContainsString('<h1 style="position:absolute;', $html);
        $this->assertDoesNotMatchRegularExpression('/property="og:image" content="(?!https?:\/\/)/', $html);
    }

    public function test_catalog_brand_product_and_news_pages_have_distinct_titles(): void
    {
        $category = Category::query()->create([
            'name' => 'SEO Unique Category',
            'slug' => 'seo-unique-category',
        ]);
        $brand = Brand::query()->create([
            'name' => 'SEO Unique Brand',
            'slug' => 'seo-unique-brand',
        ]);
        $product = Product::query()->create([
            'name' => 'SEO Unique Product',
            'price' => 1500,
            'seed_type' => 'F',
            'is_visible' => true,
            'brand_id' => $brand->id,
            'description' => 'Описание уникального тестового сорта.',
        ]);
        $news = News::query()->create([
            'title' => 'SEO Unique News',
            'slug' => 'seo-unique-news',
            'excerpt' => 'Краткий текст новости для проверки описания.',
            'content' => 'Полный текст новости.',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $pages = [
            'home' => $this->get(route('home'))->assertOk()->getContent(),
            'category' => $this->get(route('catalog.category', $category->slug))->assertOk()->getContent(),
            'brand' => $this->get(route('catalog.brand', $brand->slug))->assertOk()->getContent(),
            'product' => $this->get(route('product.show', $product->slug))->assertOk()->getContent(),
            'news' => $this->get(route('news.show', $news))->assertOk()->getContent(),
        ];

        $titles = [];
        foreach ($pages as $name => $html) {
            $this->assertSame(1, substr_count($html, '<meta name="description"'), $name);
            $this->assertSame(1, substr_count($html, 'rel="canonical"'), $name);
            $this->assertSame(1, preg_match('/<title>(.*?)<\/title>/', $html, $match), $name);
            $titles[$name] = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $this->assertStringContainsString('property="og:image"', $html, $name);
            if ($name !== 'home') {
                $this->assertStringContainsString('"@type":"BreadcrumbList"', $html, $name);
            }
        }

        $this->assertCount(count($titles), array_unique($titles));
        $this->assertStringContainsString('"@type":"Product"', $pages['product']);
        $this->assertStringContainsString('"priceCurrency":"RUB"', $pages['product']);
        $this->assertStringNotContainsString('<title>Главная</title>', $pages['product']);
        $this->assertStringContainsString('SEO Unique Brand', $pages['product']);
    }

    public function test_cart_is_noindex_and_robots_and_sitemap_are_available(): void
    {
        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('rel="canonical"', false);

        $robots = $this->get('/robots.txt')->assertOk();
        $robots->assertSee('Disallow: /cart', false);
        $robots->assertSee('Disallow: /checkout', false);
        $robots->assertSee('Sitemap: '.url('/sitemap.xml'), false);
        $robots->assertDontSee('Disallow: /catalog', false);
        $robots->assertDontSee('Disallow: /product', false);

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemap->assertSee(route('home'), false);
        $sitemap->assertSee(route('catalog.index'), false);
        $sitemap->assertDontSee(route('cart.index'), false);
    }
}
