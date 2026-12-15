<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $products = Product::query()
            ->where('is_published', true)
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at']);

        $xml = view('landing.sitemap', [
            'homeUrl' => route('landing.home'),
            'catalogUrl' => route('landing.catalog'),
            'productUrls' => $products->map(fn (Product $product): array => [
                'loc' => route('landing.product', $product->slug),
                'lastmod' => $product->updated_at?->toAtomString(),
            ])->all(),
        ])->render();

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $content = implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /login',
            'Disallow: /profile',
            'Sitemap: '.route('landing.sitemap'),
            '',
        ]);

        return response($content, 200)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
