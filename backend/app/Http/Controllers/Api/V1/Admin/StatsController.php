<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatsController extends Controller
{
    /** GET /admin/stats — cached 60 s. */
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('admin.stats', 60, function () {
            $roleCount = fn (array $roles) => DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_type', (new User)->getMorphClass())->whereIn('roles.name', $roles)
                ->distinct()->count('model_has_roles.model_id');
            $byStatus = Property::groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');

            return [
                'users' => [
                    'total' => User::count(),
                    'tenants' => $roleCount(['tenant']),
                    'owners' => $roleCount(['owner', 'pg_owner', 'agent']),
                    'suspended' => User::where('status', 'suspended')->count(),
                    'deletion_requested' => User::where('status', 'deletion_requested')->count(),
                    'new_7_days' => User::where('created_at', '>=', now()->subDays(7))->count(),
                ],
                'properties' => [
                    'total' => (int) $byStatus->sum(),
                    'by_status' => $byStatus->map(fn ($n) => (int) $n),
                    'active' => (int) ($byStatus['active'] ?? 0),
                    'pending_approval' => (int) ($byStatus['pending'] ?? 0),
                    'suspended' => (int) ($byStatus['suspended'] ?? 0),
                    'possible_duplicates' => Property::whereNotNull('duplicate_of_id')->whereIn('status', ['pending', 'active'])->count(),
                ],
                'reported_listings' => Report::where('reportable_type', (new Property)->getMorphClass())->whereIn('status', ['open', 'reviewing'])->distinct()->count('reportable_id'),
                'open_reports' => Report::whereIn('status', ['open', 'reviewing'])->count(),
                'new_contact_messages' => DB::table('contact_messages')->where('status', 'new')->count(),
                'pending_verifications' => DB::table('verifications')->where('status', 'pending')->count(),
                'pending_localities' => DB::table('localities')->where('source', 'user')->whereNull('approved_at')->where('is_active', false)->count(),
                'enquiries' => ['total' => DB::table('enquiries')->count(), 'last_7_days' => DB::table('enquiries')->where('created_at', '>=', now()->subDays(7))->count()],
                'roommate_profiles' => DB::table('roommate_profiles')->whereNull('deleted_at')->count(),
                'premium_subscriptions' => DB::table('subscriptions')->where('status', 'active')->where('ends_at', '>', now())->count(),
                'revenue' => [
                    'total' => (int) DB::table('payments')->where('status', 'captured')->sum('amount_total'),
                    'this_month' => (int) DB::table('payments')->where('status', 'captured')->where('paid_at', '>=', now()->startOfMonth())->sum('amount_total'),
                ],
                'visitors' => app(\App\Services\Analytics\VisitorCounter::class)->summary(),
                'generated_at' => now(),
            ];
        })]);
    }
}
