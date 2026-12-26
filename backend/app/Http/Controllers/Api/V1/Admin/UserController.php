<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\User;
use App\Services\Admin\AccountService;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PhoneNumber;
use App\Services\Devices\DeviceLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private AccountService $accounts) {}

    /** GET /admin/users?q=&role=&status= */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'role' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in(['active', 'suspended', 'deletion_requested'])],
            'no_listings' => ['nullable', 'boolean'],
        ]);
        $q = User::query()->with('roles:id,name', 'ownerProfile:id,user_id,type,verification_status')
            ->withExists('roommateProfile as has_roommate_profile')
            ->withCount(['properties as listings_count' => fn ($p) => $p->where('status', '<>', Property::DRAFT),
                'properties as drafts_count' => fn ($p) => $p->where('status', Property::DRAFT)]);
        // Owners, PG owners and dealers who signed up but have not submitted a listing yet (drafts don't count).
        if (! empty($f['no_listings'])) {
            $q->role(['owner', 'pg_owner', 'agent'])->where('status', User::STATUS_ACTIVE)
                ->whereDoesntHave('properties', fn ($p) => $p->where('status', '<>', Property::DRAFT));
        }
        if ($term = trim($f['q'] ?? '')) {
            $phone = PhoneNumber::normalize($term);
            $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('email', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->when($phone, fn ($w) => $w->orWhere('phone', $phone)));
        }
        $q->when($f['role'] ?? null, fn ($q, $r) => $q->role($r))->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s));
        $page = $q->latest('id')->paginate(30);
        // How many other accounts were seen on the same phone(s) as each user on this page.
        $samePhone = DB::table('user_devices as a')
            ->join('user_devices as b', fn ($j) => $j->on('a.device_hash', '=', 'b.device_hash')->on('b.user_id', '<>', 'a.user_id'))
            ->whereIn('a.user_id', $page->getCollection()->pluck('id'))
            ->groupBy('a.user_id')->selectRaw('a.user_id, COUNT(DISTINCT b.user_id) as n')->pluck('n', 'a.user_id');

        return response()->json(['data' => $page->getCollection()->map(fn ($u) => $this->present($u) + ['same_phone_accounts' => (int) ($samePhone[$u->id] ?? 0),
            'listings_count' => (int) $u->listings_count, 'drafts_count' => (int) $u->drafts_count])->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function show(User $user): JsonResponse
    {
        $user->load('roles:id,name', 'ownerProfile', 'tenantProfile');
        AuditLogger::log('admin.user_viewed', $user);

        return response()->json(['data' => $this->present($user) + [
            // Other accounts seen on the same phone (app only): a sign of extra accounts made for free listings.
            'same_phone' => DeviceLinks::otherAccounts($user)->map(fn (User $o) => [
                'id' => $o->id, 'name' => $o->name, 'phone' => $o->phone, 'status' => $o->deleted_at ? 'deleted' : $o->status, 'created_at' => $o->created_at,
            ])->values(),
            'owner_profile' => $user->ownerProfile,
            'tenant_profile' => $user->tenantProfile,
            'listings_count' => $user->properties()->where('status', '<>', Property::DRAFT)->count(),
            'drafts_count' => $user->properties()->where('status', Property::DRAFT)->count(),
            // Unfinished drafts, so staff can continue one they started for this owner.
            'drafts' => $user->properties()->where('status', Property::DRAFT)->latest('updated_at')->take(10)->get(['id', 'public_id', 'title', 'updated_at'])
                ->map(fn (Property $p) => ['id' => $p->public_id, 'title' => $p->title, 'updated_at' => $p->updated_at])->values(),
            'counts' => [
                'properties' => $user->properties()->withTrashed()->count(),
                'active_properties' => $user->properties()->where('status', 'active')->count(),
                'enquiries_sent' => \App\Models\Enquiry::where('tenant_id', $user->id)->count(),
                'reports_against' => \App\Models\Report::where('reportable_type', $user->getMorphClass())->where('reportable_id', $user->id)->count(),
            ],
        ]]);
    }

    /** POST /admin/users/{user}/suspend — { reason } */
    public function suspend(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->accounts->suspend($user, $request->user(), $data['reason']);

        return response()->json(['data' => $this->present($user->fresh('roles'))]);
    }

    public function unsuspend(Request $request, User $user): JsonResponse
    {
        $this->accounts->guardStaffTarget($user, $request->user());
        $this->accounts->unsuspend($user);

        return response()->json(['data' => $this->present($user->fresh('roles'))]);
    }

    /** PUT /admin/users/{user}/roles — { roles: [...] } (roles.manage). Marketplace + staff roles. */
    public function roles(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['roles' => ['required', 'array', 'min:1'], 'roles.*' => ['string', Rule::exists('roles', 'name')]]);
        $admin = $request->user();
        abort_if($user->id === $admin->id, 403, 'You can\'t change your own roles.');
        $grantsSuper = in_array('super_admin', $data['roles'], true) || $user->hasRole('super_admin');
        abort_if($grantsSuper && ! $admin->hasRole('super_admin'), 403, 'Only a super admin can grant or revoke super admin.');
        if ($user->hasRole('super_admin') && ! in_array('super_admin', $data['roles'], true)) {
            abort_if(User::role('super_admin')->count() <= 1, 422, 'At least one super admin must remain.');
        }

        $before = $user->getRoleNames()->all();
        $user->syncRoles($data['roles']);
        $user->tokens()->delete(); // re-login picks up the new permissions
        AuditLogger::log('user.roles_changed', $user, ['roles' => $before], ['roles' => $data['roles']]);

        return response()->json(['data' => $this->present($user->fresh('roles'))]);
    }

    /** DELETE /admin/users/{user} — purge personal data now (super admin). */
    public function destroy(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $this->accounts->guardStaffTarget($user, $request->user());
        $this->accounts->purge($user, $request->user()->id);

        return response()->json(['message' => 'Account anonymised and removed.']);
    }

    private function present(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'email' => $u->email, 'status' => $u->status, 'profile_hidden' => (bool) $u->profile_hidden,
            'suspension_reason' => $u->suspension_reason, 'roles' => $u->roles->pluck('name'),
            // Looking for a roommate (signed up for it or has a roommate profile): used to word the WhatsApp message.
            'roommate' => $u->signup_as === 'roommate' || (bool) ($u->has_roommate_profile ?? $u->roommateProfile()->exists()),
            'verification_status' => $u->relationLoaded('ownerProfile') ? $u->ownerProfile?->verification_status : null,
            'last_login_at' => $u->last_login_at, 'deletion_requested_at' => $u->deletion_requested_at, 'created_at' => $u->created_at,
        ];
    }
}
