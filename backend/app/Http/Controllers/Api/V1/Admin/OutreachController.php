<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\OutreachContact;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Owner outreach: staff paste numbers they collected and message them one at a time on WhatsApp,
 * sending each message themselves. Guards against getting the WhatsApp number banned: each number
 * once, people who said no are never offered again, and a daily limit on first messages.
 */
class OutreachController extends Controller
{
    /** First messages per day, across all staff. New numbers messaged faster than this get reported as spam. */
    public const DAILY_LIMIT = 25;

    /** GET /admin/outreach?status=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(OutreachContact::STATUSES)],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $q = OutreachContact::query()
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(trim($f['q'] ?? ''), function ($q, $term) {
                $phone = PhoneNumber::normalize($term);
                $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')
                    ->orWhere('source', 'like', '%'.addcslashes($term, '%_\\').'%')
                    ->when($phone, fn ($w) => $w->orWhere('phone', $phone)));
            })
            ->orderByRaw("status = 'new' desc")->latest('updated_at');
        $page = $q->paginate(50);
        $joined = User::whereIn('phone', $page->getCollection()->pluck('phone'))->pluck('id', 'phone');

        return response()->json([
            'data' => $page->getCollection()->map(fn (OutreachContact $c) => $this->present($c) + ['user_id' => $joined[$c->phone] ?? null])->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'stats' => [
                'by_status' => OutreachContact::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
                'messaged_today' => $this->messagedToday(),
                'daily_limit' => self::DAILY_LIMIT,
            ],
        ]);
    }

    /** GET /admin/outreach/next — the next number waiting for a first message. */
    public function next(): JsonResponse
    {
        $c = OutreachContact::where('status', 'new')->oldest('id')->first();

        return response()->json(['data' => $c ? $this->present($c) : null, 'remaining' => OutreachContact::where('status', 'new')->count(),
            'messaged_today' => $this->messagedToday(), 'daily_limit' => self::DAILY_LIMIT]);
    }

    /** POST /admin/outreach/import — { numbers: "pasted text", source? } */
    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'numbers' => ['required', 'string', 'max:40000'],
            'source' => ['nullable', 'string', 'max:80'],
        ]);
        // Numbers may come one per line or mixed with names/text: pick out every phone-like run of digits.
        preg_match_all('/(?:\+?91[\s-]*)?(?:0)?[6-9](?:[\s-]*\d){9}/', $data['numbers'], $m);
        $found = []; $invalid = 0;
        foreach ($m[0] as $raw) {
            $p = PhoneNumber::normalize($raw);
            $p ? $found[$p] = true : $invalid++;
        }
        $found = array_keys($found);
        abort_if(count($found) > 500, 422, 'Please add at most 500 numbers at a time.');

        $existing = OutreachContact::whereIn('phone', $found)->pluck('phone')->all();
        $users = User::withTrashed()->whereIn('phone', $found)->pluck('phone')->all();
        $add = array_values(array_diff($found, $existing, $users));
        $now = now();
        foreach (array_chunk($add, 200) as $chunk) {
            OutreachContact::insert(array_map(fn ($p) => ['phone' => $p, 'source' => $data['source'] ?? null, 'status' => 'new',
                'created_by' => $request->user()->id, 'created_at' => $now, 'updated_at' => $now], $chunk));
        }
        AuditLogger::log('outreach.imported', null, null, ['added' => count($add), 'source' => $data['source'] ?? null]);

        return response()->json(['added' => count($add), 'already_in_list' => count($existing),
            'already_users' => count(array_diff($users, $existing)), 'invalid' => $invalid]);
    }

    /** POST /admin/outreach/{contact}/messaged — staff opened WhatsApp with the message for this number. */
    public function messaged(Request $request, OutreachContact $contact): JsonResponse
    {
        if ($contact->status === 'new') {
            abort_if($this->messagedToday() >= self::DAILY_LIMIT, 429,
                'Today\'s limit of '.self::DAILY_LIMIT.' new people is reached. Messaging many new numbers in a day gets WhatsApp numbers banned. Continue tomorrow.');
            $contact->forceFill(['status' => 'messaged', 'messaged_at' => now(), 'messaged_by' => $request->user()->id])->save();
        }

        return response()->json(['data' => $this->present($contact), 'messaged_today' => $this->messagedToday()]);
    }

    /** PATCH /admin/outreach/{contact} — { status?, name? } */
    public function update(Request $request, OutreachContact $contact): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(OutreachContact::STATUSES)],
            'name' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $contact->fill($data)->save();

        return response()->json(['data' => $this->present($contact)]);
    }

    private function messagedToday(): int
    {
        return OutreachContact::where('messaged_at', '>=', now()->startOfDay())->count();
    }

    private function present(OutreachContact $c): array
    {
        return ['id' => $c->id, 'phone' => $c->phone, 'name' => $c->name, 'source' => $c->source, 'status' => $c->status,
            'messaged_at' => $c->messaged_at, 'created_at' => $c->created_at];
    }
}
