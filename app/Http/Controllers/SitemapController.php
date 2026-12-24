<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\BrandSubcategory;
use App\Models\Category;
use App\Models\News;
use App\Models\Product;
use App\Models\Tag;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [];

        $this->add($urls, route('home'));
        $this->add($urls, route('catalog.index'));
        $this->add($urls, route('news.index'));
        $this->add($urls, route('seedbanks.index'));
        $this->add($urls, route('delivery.index'));

        foreach (Category::query()->orderBy('id')->get(['slug', 'updated_at']) as $category) {
            $this->add($urls, route('catalog.category', $category->slug), $category->updated_at);
        }

        foreach (Brand::query()->ordered()->get(['id', 'slug', 'updated_at']) as $brand) {
            $this->add($urls, route('catalog.brand', $brand), $brand->updated_at);
        }

        $subcategories = BrandSubcategory::query()
            ->published()
            ->with('brand:id,slug')
            ->orderBy('id')
            ->get(['id', 'brand_id', 'slug', 'updated_at']);

        foreach ($subcategories as $subcategory) {
            if (! $subcategory->brand) {
                continue;
            }

            $this->add(
                $urls,
                route('catalog.brand.subcategory', [
                    'brand' => $subcategory->brand,
                    'subcategory' => $subcategory->slug,
                ]),
                $subcategory->updated_at
            );
        }

        foreach (Tag::query()->orderBy('id')->get(['slug', 'updated_at']) as $tag) {
            $this->add($urls, route('catalog.tag', $tag->slug), $tag->updated_at);
        }

        foreach (Product::query()->visibleInCatalog()->orderBy('id')->get(['slug', 'updated_at']) as $product) {
            $this->add($urls, route('product.show', $product->slug), $product->updated_at);
        }

        $news = News::query()
            ->where('is_published', true)
            ->whereNotNull('published_at')
            ->orderBy('id')
            ->get(['slug', 'updated_at']);

        foreach ($news as $item) {
            $this->add($urls, route('news.show', $item), $item->updated_at);
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($urls as $url) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>'.e($url['loc']).'</loc>';
            if (! empty($url['lastmod'])) {
                $xml[] = '    <lastmod>'.e($url['lastmod']).'</lastmod>';
            }
            $xml[] = '  </url>';
        }

        $xml[] = '</urlset>';

        return response(implode("\n", $xml), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<int, array{loc: string, lastmod?: string}>  $urls
     */
    private function add(array &$urls, string $loc, mixed $updatedAt = null): void
    {
        $urls[] = [
            'loc' => $loc,
            'lastmod' => $updatedAt ? $updatedAt->toAtomString() : null,
        ];
    }
}
