<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Auth\PhoneNumber;
use Illuminate\Database\Seeder;

/** Creates the first super admin from SUPER_ADMIN_* env vars. Skips silently if not configured. */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $cfg = config('rentmatch.super_admin');
        $phone = PhoneNumber::normalize($cfg['phone']);

        if (! $phone) {
            $this->command?->warn('SUPER_ADMIN_PHONE not set — skipping super admin creation.');

            return;
        }

        $user = User::firstOrCreate(['phone' => $phone], ['name' => $cfg['name']]);
        $user->forceFill(['phone_verified_at' => $user->phone_verified_at ?? now()]);
        if ($cfg['password'] && ! $user->password) {
            $user->password = $cfg['password'];
        }
        $user->save();
        $user->assignRole('super_admin');
        $this->command?->info("Super admin ready: {$user->maskedPhone()}");
    }
}
