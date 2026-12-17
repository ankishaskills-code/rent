<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Enquiry;
use App\Models\Favourite;
use App\Models\Property;
use App\Models\VisitRequest;
use App\Services\Engagement\MessagingService;
use App\Services\Listings\Entitlements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __construct(private MessagingService $messaging, private Entitlements $entitlements) {}

    /** GET /dashboard — tenant overview counts. */
    public function tenant(Request $request): JsonResponse
    {
        $uid = $request->user()->id;

        return response()->json(['data' => [
            'saved' => Favourite::where('user_id', $uid)->count(),
            'recently_viewed' => DB::table('recently_viewed')->where('user_id', $uid)->count(),
            'open_enquiries' => Enquiry::where('tenant_id', $uid)->whereIn('status', Enquiry::OPEN_STATUSES)->count(),
            'upcoming_visits' => VisitRequest::where('tenant_id', $uid)->where('preferred_at', '>=', now())
                ->whereIn('status', ['requested', 'confirmed', 'rescheduled'])->count(),
            'unread_messages' => $this->messaging->unreadCount($uid),
            'unread_notifications' => $request->user()->unreadNotifications()->count(),
            'roommate_requests' => DB::table('roommate_connections')->where('receiver_id', $uid)->where('status', 'pending')->count(),
        ]]);
    }

    /** GET /owner/dashboard — owner overview. */
    public function owner(Request $request): JsonResponse
    {
        $user = $request->user();
        $byStatus = Property::where('user_id', $user->id)->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');
        $totals = Property::where('user_id', $user->id)
            ->selectRaw('COALESCE(SUM(views_count),0) views, COALESCE(SUM(saves_count),0) saves, COALESCE(SUM(enquiries_count),0) enquiries, COALESCE(SUM(contact_reveals_count),0) contact_reveals')
            ->first();
        $plan = $this->entitlements->accountPlan($user);

        return response()->json(['data' => [
            'listings' => [
                'total' => (int) $byStatus->sum(),
                'active' => (int) ($byStatus['active'] ?? 0),
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'draft' => (int) ($byStatus['draft'] ?? 0),
                'paused' => (int) ($byStatus['paused'] ?? 0),
                'rented' => (int) ($byStatus['rented'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0),
                'expired' => (int) ($byStatus['expired'] ?? 0),
            ],
            'available_properties' => (int) ($byStatus['active'] ?? 0),
            'views' => (int) $totals->views,
            'saves' => (int) $totals->saves,
            'contact_reveals' => (int) $totals->contact_reveals,
            'enquiries' => [
                'total' => (int) $totals->enquiries,
                'new' => Enquiry::where('owner_id', $user->id)->where('status', 'new')->count(),
            ],
            'upcoming_visits' => VisitRequest::where('owner_id', $user->id)->where('preferred_at', '>=', now())
                ->whereIn('status', ['requested', 'confirmed', 'rescheduled'])->count(),
            'unread_messages' => $this->messaging->unreadCount($user->id),
            'plan' => ['code' => $plan->code, 'name' => $plan->name,
                'active_listings_used' => $this->entitlements->usedActiveListings($user),
                'active_listings_limit' => $plan->max_active_listings],
        ]]);
    }

    /**
     * GET /owner/properties/{property}/analytics — lifetime totals for every plan;
     * 30-day daily breakdown on plans with analytics (Premium, Featured, Business).
     */
    public function listing(Request $request, Property $property): JsonResponse
    {
        $this->authorize('viewOwn', $property);
        $hasAnalytics = $this->entitlements->accountPlan($request->user())->has_analytics
            || (bool) $this->entitlements->listingPlan($property)?->has_analytics;

        $last7 = DB::table('property_daily_stats')->where('property_id', $property->id)->where('date', '>=', now()->subDays(6)->toDateString())
            ->selectRaw('COALESCE(SUM(views),0) views, COALESCE(SUM(saves),0) saves, COALESCE(SUM(enquiries),0) enquiries, COALESCE(SUM(visit_requests),0) visit_requests, COALESCE(SUM(contact_reveals),0) contact_reveals')
            ->first();

        $daily = null;
        if ($hasAnalytics) {
            $rows = DB::table('property_daily_stats')->where('property_id', $property->id)
                ->where('date', '>=', now()->subDays(29)->toDateString())->get()->keyBy(fn ($r) => (string) $r->date);
            $daily = collect(range(29, 0))->map(function ($ago) use ($rows) {
                $d = now()->subDays($ago)->toDateString();
                $r = $rows[$d] ?? null;

                return ['date' => $d, 'views' => $r->views ?? 0, 'saves' => $r->saves ?? 0, 'enquiries' => $r->enquiries ?? 0,
                    'visit_requests' => $r->visit_requests ?? 0, 'contact_reveals' => $r->contact_reveals ?? 0];
            });
        }

        return response()->json(['data' => [
            'lifetime' => ['views' => $property->views_count, 'saves' => $property->saves_count,
                'enquiries' => $property->enquiries_count, 'contact_reveals' => $property->contact_reveals_count],
            'last_7_days' => array_map('intval', (array) $last7),
            'daily' => $daily,
            'advanced_analytics' => $hasAnalytics,
            'upgrade_hint' => $hasAnalytics || ! \App\Support\Billing::paidPlansEnabled() ? null : 'Upgrade to Premium to see day-by-day views and enquiries.',
        ]]);
    }
}
