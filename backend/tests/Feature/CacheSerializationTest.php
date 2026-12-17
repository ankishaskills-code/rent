<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Page;
use App\Models\SeoMeta;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Regression: cached values must be plain arrays. With object unserialization disabled
 * (config/cache.php serializable_classes = false), a cached Eloquent model/collection comes back as
 * __PHP_Incomplete_Class on the SECOND request. The array store in other tests doesn't serialize, so use a real one.
 */
class CacheSerializationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'file', 'cache.stores.file.path' => storage_path('framework/cache/test-'.uniqid())]);
        Cache::flush();
    }

    public function test_reference_and_content_endpoints_survive_cache_hits(): void
    {
        Page::create(['slug' => 'cache-check', 'title' => 'About', 'body' => '<p>Hi</p>', 'is_published' => true]);
        SeoMeta::create(['path' => '/lakhimpur-kheri', 'title' => 'Rentals in Lakhimpur Kheri']);
        $b = new Banner(['title' => 'List free', 'placement' => 'home', 'is_active' => true]);
        $b->image_path = 'banners/x.webp';
        $b->save();

        foreach ([1, 2] as $pass) { // pass 2 is served from cache
            $this->getJson('/api/v1/cities')->assertOk()->assertJsonPath('data.0.slug', 'lakhimpur-kheri');
            $this->getJson('/api/v1/cities/lakhimpur-kheri/localities')->assertOk()->assertJsonPath('data.0.slug', fn ($v) => is_string($v));
            $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.children.0.slug', fn ($v) => is_string($v));
            $this->getJson('/api/v1/amenities')->assertOk()->assertJsonPath('data.0.name', fn ($v) => is_string($v));
            $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.settings.default_city', 'lakhimpur-kheri');
            $this->getJson('/api/v1/pages/cache-check')->assertOk()->assertJsonPath('data.title', 'About');
            $this->getJson('/api/v1/seo?path=/lakhimpur-kheri')->assertOk()->assertJsonPath('data.title', 'Rentals in Lakhimpur Kheri');
            $this->getJson('/api/v1/banners?placement=home')->assertOk()->assertJsonPath('data.0.title', 'List free');
            $this->assertStringNotContainsString('__PHP_Incomplete_Class', $this->getJson('/api/v1/cities')->getContent(), "pass {$pass}");
        }
    }
}
