<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * GET /admin/analytics?days=7|30|90 — how people use the site: visitors, searches, listing views,
 * enquiries and whether owners reply. Only counts and timings: chat message text is never read here.
 */
class AnalyticsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['nullable', Rule::in(['7', '30', '90'])]]);
        $days = (int) ($data['days'] ?? 30);

        return response()->json(['data' => Cache::remember("admin.analytics.$days", 120, fn () => $this->build($days))]);
    }

    private function build(int $days): array
    {
        $fromDay = today()->subDays($days - 1)->toDateString();
        $from = today()->subDays($days - 1)->startOfDay();

        $enquiries = $this->enquiriesWithFirstReply($from);
        $replied = $enquiries->filter(fn ($e) => $e->replied_at !== null);
        $replyMinutes = $replied->map(fn ($e) => max(0, (int) round((strtotime($e->replied_at) - strtotime($e->created_at)) / 60)))->sort()->values();
        $stats = DB::table('property_daily_stats')->where('date', '>=', $fromDay)
            ->selectRaw('COALESCE(SUM(views),0) views, COALESCE(SUM(saves),0) saves')->first();
        $visitors = DB::table('visitor_days')->whereIn('channel', ['web', 'app'])->where('day', '>=', $fromDay);

        return [
            'days' => $days,
            'from' => $fromDay,
            'daily' => $this->daily($fromDay, $days),
            'funnel' => [
                'visitors' => (clone $visitors)->distinct()->count('visitor'),
                'searchers' => DB::table('search_logs')->where('day', '>=', $fromDay)->distinct()->count('visitor'),
                'listing_views' => (int) $stats->views,
                'saves' => (int) $stats->saves,
                'enquiries' => $enquiries->count(),
                'owner_replied' => $replied->count(),
                'visit_requests' => DB::table('visit_requests')->where('created_at', '>=', $from)->count(),
                'contact_unlocks' => DB::table('contact_unlocks')->where('created_at', '>=', $from)->count(),
                'signups' => DB::table('users')->where('created_at', '>=', $from)->count(),
            ],
            'replies' => [
                'rate' => $enquiries->count() ? round(100 * $replied->count() / $enquiries->count()) : null,
                'median_minutes' => $replyMinutes->count() ? $replyMinutes[intdiv($replyMinutes->count(), 2)] : null,
                'unanswered' => $this->unanswered(),
            ],
            'listings' => $this->listings($fromDay),
            'searches' => $this->searches($fromDay),
        ];
    }

    /** Enquiries since $from with the time the owner first answered (chat message or status change). */
    private function enquiriesWithFirstReply($from): Collection
    {
        $firstMsg = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.context_type', 'enquiry')->whereColumn('conversations.context_id', 'enquiries.id')
            ->whereColumn('messages.sender_id', 'enquiries.owner_id')->selectRaw('MIN(messages.created_at)');

        return DB::table('enquiries')->where('enquiries.created_at', '>=', $from)
            ->select('enquiries.id', 'enquiries.created_at', 'enquiries.responded_at')->selectSub($firstMsg, 'first_msg')->get()
            ->map(function ($e) {
                $times = array_filter([$e->responded_at, $e->first_msg]);
                $e->replied_at = $times ? min($times) : null;

                return $e;
            });
    }

    /** Enquiries older than 24 hours (last 30 days) the owner has not answered — so admins can nudge them. */
    private function unanswered(): array
    {
        $ownerMsg = DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.context_type', 'enquiry')->whereColumn('conversations.context_id', 'enquiries.id')
            ->whereColumn('messages.sender_id', 'enquiries.owner_id');

        return DB::table('enquiries')
            ->join('properties', 'properties.id', '=', 'enquiries.property_id')
            ->join('users as owners', 'owners.id', '=', 'enquiries.owner_id')
            ->whereNull('enquiries.responded_at')->whereIn('enquiries.status', ['new'])
            ->whereBetween('enquiries.created_at', [now()->subDays(30), now()->subDay()])
            ->whereNotExists($ownerMsg)
            ->orderBy('enquiries.created_at')->limit(50)
            ->get(['enquiries.id', 'enquiries.created_at', 'properties.public_id', 'properties.title', 'owners.id as owner_id', 'owners.name as owner_name'])
            ->map(fn ($e) => [
                'id' => $e->id, 'created_at' => $e->created_at,
                'hours' => (int) floor((time() - strtotime($e->created_at)) / 3600),
                'property' => ['id' => $e->public_id, 'title' => $e->title],
                'owner' => ['id' => $e->owner_id, 'name' => $e->owner_name],
            ])->all();
    }

    private function daily(string $fromDay, int $days): array
    {
        $group = fn ($q, string $col) => $q->groupBy('d')->selectRaw("DATE($col) d, COUNT(*) n")->pluck('n', 'd');
        $visitors = DB::table('visitor_days')->where('day', '>=', $fromDay)->whereIn('channel', ['web', 'app'])
            ->groupBy('day', 'channel')->selectRaw('day, channel, COUNT(*) n')->get()
            ->groupBy(fn ($r) => substr((string) $r->day, 0, 10));
        $views = DB::table('property_daily_stats')->where('date', '>=', $fromDay)->groupBy('date')->selectRaw('date, SUM(views) n')
            ->get()->mapWithKeys(fn ($r) => [substr((string) $r->date, 0, 10) => (int) $r->n]);
        $searches = DB::table('search_logs')->where('day', '>=', $fromDay)->groupBy('day')->selectRaw('day, COUNT(*) n')
            ->get()->mapWithKeys(fn ($r) => [substr((string) $r->day, 0, 10) => (int) $r->n]);
        $enq = $group(DB::table('enquiries')->where('created_at', '>=', $fromDay), 'created_at');
        $msgs = $group(DB::table('messages')->where('created_at', '>=', $fromDay), 'created_at');

        return collect(range($days - 1, 0))->map(function ($ago) use ($visitors, $views, $searches, $enq, $msgs) {
            $d = today()->subDays($ago)->toDateString();
            $v = $visitors->get($d, collect());

            return [
                'day' => $d,
                'web' => (int) ($v->firstWhere('channel', 'web')->n ?? 0),
                'app' => (int) ($v->firstWhere('channel', 'app')->n ?? 0),
                'searches' => $searches[$d] ?? 0,
                'views' => $views[$d] ?? 0,
                'enquiries' => (int) ($enq[$d] ?? 0),
                'messages' => (int) ($msgs[$d] ?? 0),
            ];
        })->values()->all();
    }

    private function listings(string $fromDay): array
    {
        $rows = DB::table('property_daily_stats')->join('properties', 'properties.id', '=', 'property_daily_stats.property_id')
            ->leftJoin('localities', 'localities.id', '=', 'properties.locality_id')
            ->where('property_daily_stats.date', '>=', $fromDay)->whereNull('properties.deleted_at')
            ->groupBy('properties.id', 'properties.public_id', 'properties.title', 'properties.status', 'localities.name')
            ->selectRaw('properties.public_id, properties.title, properties.status, localities.name locality,
                SUM(views) views, SUM(saves) saves, SUM(property_daily_stats.enquiries) enquiries, SUM(contact_reveals) reveals')
            ->orderByDesc('views')->limit(200)->get()
            ->map(fn ($r) => ['id' => $r->public_id, 'title' => $r->title, 'status' => $r->status, 'locality' => $r->locality,
                'views' => (int) $r->views, 'saves' => (int) $r->saves, 'enquiries' => (int) $r->enquiries, 'reveals' => (int) $r->reveals]);

        return [
            'top' => $rows->take(10)->values()->all(),
            'no_enquiries' => $rows->filter(fn ($r) => $r['views'] >= 5 && $r['enquiries'] === 0 && $r['reveals'] === 0)->take(10)->values()->all(),
        ];
    }

    private function searches(string $fromDay): array
    {
        $base = fn () => DB::table('search_logs')->where('search_logs.day', '>=', $fromDay);
        $byLocality = $base()->leftJoin('localities', 'localities.id', '=', 'search_logs.locality_id')->whereNotNull('search_logs.locality_id')
            ->groupBy('search_logs.locality_id', 'localities.name', 'localities.name_hi')
            ->selectRaw('search_logs.locality_id id, localities.name, localities.name_hi, COUNT(*) n, SUM(CASE WHEN results = 0 THEN 1 ELSE 0 END) zero')
            ->orderByDesc('n')->limit(15)->get();
        $supply = Property::published()->whereIn('locality_id', $byLocality->pluck('id'))->groupBy('locality_id')
            ->selectRaw('locality_id, COUNT(*) n')->pluck('n', 'locality_id');
        $count = fn (string $col) => $base()->whereNotNull($col)->groupBy($col)->selectRaw("$col v, COUNT(*) n, SUM(CASE WHEN results = 0 THEN 1 ELSE 0 END) zero")
            ->orderByDesc('n')->limit(10)->get()->map(fn ($r) => ['value' => $r->v, 'count' => (int) $r->n, 'zero' => (int) $r->zero])->all();
        $buckets = [[0, 2000], [2001, 4000], [4001, 6000], [6001, 10000], [10001, null]];

        return [
            'total' => $base()->count(),
            'zero_results' => $base()->where('results', 0)->count(),
            'localities' => $byLocality->map(fn ($r) => ['name' => $r->name, 'name_hi' => $r->name_hi, 'count' => (int) $r->n,
                'zero' => (int) $r->zero, 'live_listings' => (int) ($supply[$r->id] ?? 0)])->all(),
            'categories' => $count('category'),
            'purposes' => $count('purpose'),
            'queries' => $count('q'),
            'budgets' => collect($buckets)->map(fn ($b) => ['min' => $b[0], 'max' => $b[1],
                'count' => $base()->where('max_rent', '>=', $b[0])->when($b[1], fn ($q) => $q->where('max_rent', '<=', $b[1]))->count()])->all(),
            'zero_recent' => $base()->where('results', 0)->leftJoin('localities', 'localities.id', '=', 'search_logs.locality_id')
                ->orderByDesc('search_logs.id')->limit(20)
                ->get(['search_logs.day', 'search_logs.source', 'localities.name as locality', 'search_logs.category', 'search_logs.purpose', 'search_logs.max_rent', 'search_logs.q'])->all(),
        ];
    }
}
