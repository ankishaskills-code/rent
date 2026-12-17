<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Before launch: removes every test account and everything they made (listings, photos, chats, roommate
 * profiles, payments, alerts...), keeping only the phone numbers you name plus admin staff accounts.
 * Cities, categories, plans, settings, pages and banners are not touched.
 *
 * Without --yes it only shows what would be removed.
 */
class LaunchCleanup extends Command
{
    protected $signature = 'launch:cleanup {--keep=* : Phone number to keep (repeatable)} {--yes : Really delete}';

    protected $description = 'Remove all test users and their data, keeping the given phone numbers and admin staff';

    public function handle(): int
    {
        $phones = array_values(array_filter(array_map(fn ($p) => PhoneNumber::normalize($p), (array) $this->option('keep'))));
        if ($phones === [] || count($phones) !== count((array) $this->option('keep'))) {
            $this->error('Give at least one valid phone number to keep, e.g. --keep=9415558340');

            return self::FAILURE;
        }
        $kept = User::withTrashed()->whereIn('phone', $phones)->get();
        if ($kept->count() !== count($phones)) {
            $this->error('No account found for: '.implode(', ', array_diff($phones, $kept->pluck('phone')->all())).'. Nothing was deleted.');

            return self::FAILURE;
        }
        $staff = User::role(['admin', 'super_admin'])->get();
        $keep = $kept->merge($staff)->unique('id');
        $keepIds = $keep->pluck('id')->all();

        $victims = DB::table('users')->whereNotIn('id', $keepIds)->pluck('id')->all();
        $props = DB::table('properties')->whereIn('user_id', $victims)->pluck('id')->all();

        $this->info('Accounts that stay:');
        $this->table(['ID', 'Phone', 'Name', 'Roles'], $keep->map(fn (User $u) => [$u->id, $this->mask($u->phone), $u->name, $u->getRoleNames()->implode(', ')])->all());
        $this->info('Listings that stay:');
        $this->table(['ID', 'Title', 'Status'], DB::table('properties')->whereIn('user_id', $keepIds)->get(['id', 'title', 'status'])
            ->map(fn ($p) => [$p->id, $p->title, $p->status])->all());

        $this->info('Will be removed:');
        $this->table(['What', 'Count'], [
            ['Test accounts', count($victims)],
            ['Their listings (with photos)', count($props)],
            ['Roommate profiles', DB::table('roommate_profiles')->whereIn('user_id', $victims)->count()],
            ['Chat messages', DB::table('messages')->whereIn('sender_id', $victims)->count()],
            ['Payments', DB::table('payments')->whereIn('user_id', $victims)->count()],
            ['Contact-form messages (test)', DB::table('contact_messages')->where(fn ($q) => $q->whereNull('user_id')->orWhereIn('user_id', $victims))->count()],
            ['Login codes and notifications', DB::table('otp_codes')->count() + DB::table('notifications')->count()],
        ]);

        if (! $this->option('yes')) {
            $this->warn('Nothing deleted yet. Check the lists above, then run again with --yes to delete.');

            return self::SUCCESS;
        }

        $files = $this->filesOf($victims, $props);

        DB::transaction(function () use ($victims, $props, $keepIds) {
            $messages = DB::table('messages')->whereIn('sender_id', $victims)->pluck('id')->all();
            $profiles = DB::table('roommate_profiles')->whereIn('user_id', $victims)->pluck('id')->all();
            foreach (['user' => [User::class, $victims], 'property' => [\App\Models\Property::class, $props],
                'roommate_profile' => [\App\Models\RoommateProfile::class, $profiles], 'message' => [\App\Models\Message::class, $messages]] as $alias => [$class, $ids]) {
                $types = [$alias, $class];
                DB::table('reports')->whereIn('reportable_type', $types)->whereIn('reportable_id', $ids)->delete();
                DB::table('audit_logs')->whereIn('subject_type', $types)->whereIn('subject_id', $ids)->delete();
            }

            // Money records block user deletes, so they go first (test payments only).
            $payments = DB::table('payments')->whereIn('user_id', $victims)->pluck('id')->all();
            DB::table('invoices')->whereIn('user_id', $victims)->orWhereIn('payment_id', $payments)->delete();
            DB::table('payments')->whereIn('id', $payments)->delete();
            DB::table('subscriptions')->whereIn('user_id', $victims)->delete();

            // Chats with a test account (also ones with a real member: the other side is gone).
            DB::table('conversations')->whereIn('id', DB::table('conversation_participants')->whereIn('user_id', $victims)->pluck('conversation_id'))->delete();
            DB::table('properties')->whereIn('id', $props)->delete(); // photos, rooms, favourites, enquiries... cascade

            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $victims)->delete();
            DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $victims)->delete();
            DB::table('model_has_permissions')->where('model_type', User::class)->whereIn('model_id', $victims)->delete();
            DB::table('user_devices')->whereIn('user_id', $victims)->delete();
            DB::table('sessions')->whereIn('user_id', $victims)->delete();
            DB::table('users')->whereIn('id', $victims)->delete(); // profiles, chats, connections, alerts... cascade

            DB::table('contact_messages')->where(fn ($q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $keepIds))->delete();
            DB::table('otp_codes')->delete();
            DB::table('notifications')->delete();
        });

        foreach ($files as $disk => $paths) {
            Storage::disk($disk)->delete(array_values(array_unique($paths)));
        }
        Cache::flush();

        $this->info('Done. Removed '.count($victims).' test accounts and '.count($props).' listings.');

        return self::SUCCESS;
    }

    /** @return array<string, list<string>> photo, avatar and document files to delete after the database change */
    private function filesOf(array $users, array $props): array
    {
        $files = [];
        foreach (DB::table('property_media')->whereIn('property_id', $props)->get(['disk', 'path', 'variants']) as $m) {
            $variants = array_values((array) (json_decode((string) $m->variants, true) ?? []));
            array_push($files[$m->disk] ??= [], ...array_filter([$m->path, ...$variants], 'is_string'));
        }
        foreach (DB::table('users')->whereIn('id', $users)->whereNotNull('avatar_path')->pluck('avatar_path') as $p) {
            $files['public'][] = $p;
        }
        foreach (DB::table('verifications')->whereIn('user_id', $users)->whereNotNull('document_path')->pluck('document_path') as $p) {
            $files['local'][] = $p;
        }

        return $files;
    }

    private function mask(string $phone): string
    {
        return str_starts_with($phone, 'del') ? $phone : substr($phone, 0, 4).'xxxx'.substr($phone, -2);
    }
}
