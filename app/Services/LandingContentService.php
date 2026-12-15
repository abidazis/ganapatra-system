<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;

class LandingContentService
{
    public function __construct(private ImageService $images) {}

    /**
     * Gabungkan default config/landing.php dengan override dari tabel settings.
     *
     * Key override yang didukung:
     * landing.hero_badge, landing.hero_title, landing.hero_subtitle,
     * landing.about_title, landing.about_body, landing.testimonials,
     * landing.faq, landing.gallery, landing.map_embed_url.
     *
     * @return array<string, mixed>
     */
    public function content(): array
    {
        $config = config('landing');

        $hero = $config['hero'];
        $hero = $this->overrideString($hero, 'badge', 'landing.hero_badge');
        $hero = $this->overrideString($hero, 'title', 'landing.hero_title');
        $hero = $this->overrideString($hero, 'subtitle', 'landing.hero_subtitle');

        $about = $config['about'];
        $about = $this->overrideString($about, 'title', 'landing.about_title');
        $about = $this->overrideString($about, 'body', 'landing.about_body');

        return [
            'meta' => $config['meta'],
            'hero' => $hero,
            'services' => $config['services'],
            'about' => $about,
            'steps' => $config['steps'],
            'testimonials' => $this->overrideArray($config['testimonials'], 'landing.testimonials'),
            'faq' => $this->overrideArray($config['faq'], 'landing.faq'),
            'gallery' => $this->resolveGallery($config['gallery']),
            'map_embed_url' => $this->resolveMapEmbedUrl($config['map_embed_url'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $target
     * @return array<string, mixed>
     */
    private function overrideString(array $target, string $field, string $settingKey): array
    {
        $override = Setting::get($settingKey);

        if (is_string($override) && trim($override) !== '') {
            $target[$field] = trim($override);
        }

        return $target;
    }

    /**
     * @param  list<array<string, mixed>>  $default
     * @return list<array<string, mixed>>
     */
    private function overrideArray(array $default, string $settingKey): array
    {
        $override = Setting::get($settingKey);

        if (is_array($override) && $override !== []) {
            return array_values($override);
        }

        return $default;
    }

    /**
     * @param  list<array<string, mixed>>  $default
     * @return list<array<string, mixed>>
     */
    private function resolveGallery(array $default): array
    {
        $override = Setting::get('landing.gallery');

        if (is_array($override) && $override !== []) {
            return array_values(array_map(function (mixed $item): array {
                if (is_string($item)) {
                    return ['url' => $this->images->url($item), 'title' => '', 'subtitle' => ''];
                }

                if (! is_array($item)) {
                    return ['url' => null, 'title' => '', 'subtitle' => ''];
                }

                $url = $item['url'] ?? (isset($item['path']) ? $this->images->url((string) $item['path']) : null);

                return [
                    'url' => $url,
                    'title' => (string) ($item['title'] ?? ''),
                    'subtitle' => (string) ($item['subtitle'] ?? ''),
                ];
            }, $override));
        }

        $products = Product::query()
            ->with('category')
            ->where('is_published', true)
            ->whereNotNull('thumbnail_path')
            ->latest()
            ->limit((int) config('ganapatra.landing.gallery_limit', 8))
            ->get();

        if ($products->isEmpty()) {
            return $default;
        }

        return $products->map(fn (Product $product): array => [
            'url' => $this->images->url($product->thumbnail_path),
            'title' => $product->name,
            'subtitle' => $product->category?->name ?? '',
        ])->all();
    }

    private function resolveMapEmbedUrl(?string $default): ?string
    {
        $override = Setting::get('landing.map_embed_url');

        if (is_string($override) && trim($override) !== '') {
            return trim($override);
        }

        if (is_string($default) && trim($default) !== '') {
            return trim($default);
        }

        $address = Setting::get('company.address');

        if (is_string($address) && trim($address) !== '') {
            return 'https://www.google.com/maps?q='.urlencode($address).'&output=embed';
        }

        return null;
    }
}
