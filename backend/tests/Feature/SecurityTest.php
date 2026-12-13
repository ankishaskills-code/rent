<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    /** Every API route, with placeholders filled so the URL resolves. */
    private function apiRoutes(): array
    {
        return collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/v1/'))
            ->flatMap(fn (Route $r) => collect($r->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => [$m, $r]))
            ->map(function ($pair) {
                [$method, $r] = $pair;
                // Respect numeric route constraints so the route actually matches.
                foreach ($r->wheres as $param => $regex) {
                    if (str_contains($regex, '\d') || str_contains($regex, '[0-9]+')) {
                        $r->setUri(str_replace('{'.$param.'}', '999999', $r->uri()));
                    }
                }
                $uri = preg_replace(['/\{(property|id)\}/', '/\{citySlug\}/', '/\{slug\}/', '/\{action\}/', '/\{[a-zA-Z]+\}/'],
                    ['01zzzzzzzzzzzzzzzzzzzzzzzz', 'lakhimpur-kheri', 'about', 'pause', '999999'], $r->uri());

                return [$method, '/'.$uri, $r->gatherMiddleware()];
            })->values()->all();
    }

    public function test_every_authenticated_route_rejects_anonymous_requests(): void
    {
        $checked = 0;
        foreach ($this->apiRoutes() as [$method, $uri, $mw]) {
            if (! in_array('auth:sanctum', $mw, true)) {
                continue;
            }
            $status = $this->json($method, $uri)->status();
            $this->assertSame(401, $status, "{$method} {$uri} should require login, got {$status}");
            $checked++;
        }
        $this->assertGreaterThan(100, $checked);
    }

    public function test_every_admin_route_denies_a_regular_user(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $owner = User::factory()->withRole('owner')->create();
        $checked = 0;
        foreach ($this->apiRoutes() as [$method, $uri, $mw]) {
            if (! str_starts_with($uri, '/api/v1/admin/')) {
                continue;
            }
            $this->assertTrue(collect($mw)->contains(fn ($m) => str_starts_with($m, 'permission:')), "{$uri} has no permission middleware");
            foreach ([$tenant, $owner] as $u) {
                $status = $this->actingAs($u)->json($method, $uri)->status();
                $this->assertContains($status, [403, 404], "{$method} {$uri} must deny a regular user, got {$status}");
            }
            $checked++;
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_owner_routes_deny_tenants(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $p = Property::factory()->active()->create();
        foreach ($this->apiRoutes() as [$method, $uri, $mw]) {
            if (! str_starts_with($uri, '/api/v1/owner/')) {
                continue;
            }
            $uri = str_replace('01zzzzzzzzzzzzzzzzzzzzzzzz', $p->public_id, $uri);
            $status = $this->actingAs($tenant)->json($method, $uri)->status();
            $this->assertContains($status, [403, 404], "{$method} {$uri} must deny a tenant, got {$status}");
        }
    }

    public function test_security_headers_and_no_caching_of_personal_data(): void
    {
        $this->getJson('/api/v1/cities')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/v1/me')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_cors_only_allows_configured_origins(): void
    {
        $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/v1/cities')->assertHeaderMissing('Access-Control-Allow-Origin');
        config(['cors.allowed_origins' => ['https://rentmyghar.com']]);
        $this->withHeaders(['Origin' => 'https://rentmyghar.com'])->getJson('/api/v1/cities')->assertHeader('Access-Control-Allow-Origin', 'https://rentmyghar.com');
    }

    public function test_avatar_is_reencoded_and_exif_location_removed(): void
    {
        Storage::fake('public');
        $u = User::factory()->create();
        // A JPEG carrying an EXIF block with a GPS tag marker.
        $img = imagecreatetruecolor(300, 300);
        ob_start(); imagejpeg($img); $jpeg = ob_get_clean();
        $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x88\x25\0\x04\0\0\0\x01\0\0\0\x1aGPSLatitude27.94N";
        $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
        $file = UploadedFile::fake()->createWithContent('me.jpg', $withExif);

        $this->actingAs($u)->postJson('/api/v1/me/avatar', ['avatar' => $file])->assertOk();
        $path = $u->fresh()->avatar_path;
        $this->assertStringEndsWith('.webp', $path);
        $stored = Storage::disk('public')->get($path);
        $this->assertStringStartsWith('RIFF', $stored);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
    }

    public function test_data_export_contains_own_data_only(): void
    {
        $u = User::factory()->withRole('tenant')->create(['name' => 'Neha Singh']);
        $other = Property::factory()->active()->create();
        $this->actingAs($u)->postJson("/api/v1/properties/{$other->public_id}/enquiries", ['message' => 'Is it available?']);
        $json = $this->actingAs($u)->getJson('/api/v1/me/export')->assertOk()
            ->assertJsonPath('data.account.name', 'Neha Singh')->assertJsonPath('data.enquiries_sent.0.message', 'Is it available?')->getContent();
        $this->assertStringNotContainsString($other->owner->phone, $json);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.data_exported', 'actor_id' => $u->id]);
    }
}
