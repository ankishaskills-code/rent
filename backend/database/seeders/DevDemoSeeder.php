<?php

namespace Database\Seeders;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Services\Listings\ImageProcessor;
use App\Services\Pg\PgInventory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT ONLY — sample listings for building and screenshotting the website.
 * Not part of DatabaseSeeder; refuses to run in production. Run: php artisan db:seed --class=DevDemoSeeder
 */
class DevDemoSeeder extends Seeder
{
    private const LISTINGS = [
        // [category, locality, title, rent ₹, deposit ₹, bedrooms, furnishing, tenant, gender, colour]
        ['2-bhk', 'kashi-nagar', '2 BHK family flat with balcony in Kashi Nagar', 8500, 17000, 2, 'semi', 'family', 'any', [20, 120, 110]],
        ['1-bhk', 'bahadur-nagar', 'Compact 1 BHK near Bahadur Nagar market', 5500, 11000, 1, 'full', 'any', 'any', [200, 120, 60]],
        ['3-bhk', 'bajpai-colony', 'Spacious 3 BHK independent floor, Bajpai Colony', 14000, 28000, 3, 'unfurnished', 'family', 'any', [90, 60, 140]],
        ['single-room', 'kashi-nagar', 'Furnished single room for working professional', 3500, 3500, null, 'full', 'bachelor', 'male', [40, 90, 160]],
        ['independent-house', 'lakhimpur-city', 'Independent house with parking, Lakhimpur city', 18000, 36000, 3, 'semi', 'family', 'any', [150, 90, 40]],
        ['double-sharing-room', 'gola-gokarannath', 'Double sharing room near Gola temple road', 2500, 2500, null, 'semi', 'bachelor', 'any', [60, 140, 90]],
        ['single-flat', 'kheri', 'Single flat on first floor, Kheri', 6500, 13000, 2, 'semi', 'any', 'any', [110, 110, 50]],
        ['2-bhk', 'bahadur-nagar', 'New 2 BHK with modular kitchen, Bahadur Nagar', 9500, 19000, 2, 'full', 'any', 'any', [30, 100, 150]],
    ];

    public function run(ImageProcessor $images, PgInventory $inventory): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DevDemoSeeder must never run in production.');
        }
        $owner = $this->user('919800000001', 'Ramesh Gupta', 'owner');
        $pgOwner = $this->user('919800000002', 'Seema Verma', 'pg_owner');
        $pgOwner->ownerProfile()->update(['business_name' => 'Shanti Girls PG', 'verification_status' => 'verified', 'verified_at' => now()]);

        foreach (self::LISTINGS as $i => [$cat, $loc, $title, $rent, $dep, $beds, $furn, $tenant, $gender, $rgb]) {
            $p = $this->listing($owner, $cat, $loc, $title, $rent, $dep, $beds, $furn, $tenant, $gender, $i);
            $this->photos($p, $images, $rgb, 3);
            if ($i === 0) {
                $p->forceFill(['is_featured' => true, 'is_premium' => true, 'featured_until' => now()->addDays(20)])->save();
            }
        }

        foreach ([['girls-pg', 'kashi-nagar', 'Shanti Girls PG with homely food', [180, 80, 120]], ['boys-pg', 'bahadur-nagar', 'Boys PG near coaching centres, Bahadur Nagar', [60, 80, 180]]] as $j => [$cat, $loc, $title, $rgb]) {
            $p = $this->listing($pgOwner, $cat, $loc, $title, 4000, 4000, null, 'full', 'any', $cat === 'girls-pg' ? 'female' : 'male', 20 + $j, true);
            $this->photos($p, $images, $rgb, 3);
            $p->pgRooms()->create(['label' => 'Double sharing AC', 'sharing' => 2, 'total_rooms' => 4, 'total_beds' => 8, 'occupied_beds' => 6, 'rent_per_bed' => 550000, 'food_charges' => 250000, 'ac' => true, 'attached_bathroom' => true]);
            $p->pgRooms()->create(['label' => 'Triple sharing', 'sharing' => 3, 'total_rooms' => 3, 'total_beds' => 9, 'occupied_beds' => $j === 1 ? 9 : 7, 'rent_per_bed' => 400000, 'food_charges' => 250000]);
            $inventory->sync($p->refresh());
        }
        $this->command?->info('Demo data ready: '.Property::count().' listings. Demo logins: 9800000001 (owner), 9800000002 (PG owner).');
    }

    private function user(string $phone, string $name, string $role): User
    {
        $u = User::firstOrCreate(['phone' => $phone], ['name' => $name]);
        $u->forceFill(['phone_verified_at' => now()])->save();
        if (! $u->hasRole($role)) {
            \App\Http\Controllers\Api\V1\AuthController::assignSelfRole($u, $role);
        }

        return $u->fresh();
    }

    private function listing(User $owner, string $cat, string $loc, string $title, int $rent, int $dep, ?int $beds, string $furn, string $tenant, string $gender, int $i, bool $food = false): Property
    {
        $locality = Locality::where('slug', $loc)->firstOrFail();
        $p = new Property([
            'category_id' => PropertyCategory::where('slug', $cat)->value('id'), 'locality_id' => $locality->id,
            'title' => $title, 'description' => "Sample listing for local development. {$title}. Close to market, school and bus stand; 24x7 water and good ventilation.",
            'address' => 'Demo address '.($i + 1).', '.$locality->name, 'lat' => 27.9479 + (($i % 5) - 2) * 0.006, 'lng' => 80.7820 + (intdiv($i, 5) - 1) * 0.007,
            'rent' => $rent * 100, 'deposit' => $dep * 100, 'maintenance' => 0, 'available_from' => now()->addDays($i % 10)->toDateString(),
            'furnishing' => $furn, 'bedrooms' => $beds, 'bathrooms' => $beds ? max(1, $beds - 1) : 1, 'floor' => $i % 3, 'total_floors' => 3,
            'tenant_pref' => $tenant, 'gender_pref' => $gender, 'food_available' => $food, 'power_backup' => $i % 2 === 0, 'water_supply' => '24x7',
            'parking' => $i % 2 ? 'bike' : 'both', 'contact_pref' => $i % 3 === 0 ? 'all' : ($i % 3 === 1 ? 'whatsapp' : 'chat'),
        ]);
        $p->user_id = $owner->id;
        $p->city_id = $locality->city_id;
        $p->forceFill(['status' => 'active', 'published_at' => now()->subHours(30 - $i), 'expires_at' => now()->addDays(50), 'views_count' => 10 + $i * 7])->save();
        $p->amenities()->sync(\App\Models\Amenity::inRandomOrder()->limit(6)->pluck('id'));

        return $p;
    }

    /** Plain illustrative images (gradient + simple house outline). */
    private function photos(Property $p, ImageProcessor $images, array $rgb, int $n): void
    {
        for ($k = 0; $k < $n; $k++) {
            $img = imagecreatetruecolor(1200, 900);
            for ($y = 0; $y < 900; $y++) {
                $f = $y / 900;
                imageline($img, 0, $y, 1200, $y, imagecolorallocate($img, (int) min(255, $rgb[0] + 90 * $f + $k * 15), (int) min(255, $rgb[1] + 60 * $f), (int) min(255, $rgb[2] + 40 * $f)));
            }
            $white = imagecolorallocatealpha($img, 255, 255, 255, 40);
            imagefilledpolygon($img, [600, 230, 860, 430, 340, 430], $white);
            imagefilledrectangle($img, 400, 430, 800, 680, $white);
            $tmp = tempnam(sys_get_temp_dir(), 'demo').'.jpg';
            imagejpeg($img, $tmp, 85);
            imagedestroy($img);

            $r = $images->process($tmp);
            unlink($tmp);
            $media = $p->media()->create(['type' => 'image', 'status' => 'ready', 'disk' => 'public', 'path' => 'x', 'is_thumbnail' => $k === 0, 'sort' => $k]);
            $paths = [];
            foreach ($r['variants'] as $name => $bin) {
                Storage::disk('public')->put($paths[$name] = "properties/{$p->id}/{$media->id}-{$name}.webp", $bin, 'public');
            }
            $media->update(['path' => $paths['large'], 'variants' => $paths, 'width' => $r['width'], 'height' => $r['height'], 'phash' => $r['phash'], 'mime' => 'image/webp']);
        }
    }
}
