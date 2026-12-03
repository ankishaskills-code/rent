<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Property;
use App\Services\Audit\AuditLogger;
use App\Services\Engagement\PropertyStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ContactController extends Controller
{
    public const DAILY_LIMIT = 20;

    /**
     * POST /properties/{id}/contact — reveals call / WhatsApp details per the owner's contact preference.
     * Logged-in users only, limited per day, every reveal is logged.
     */
    public function reveal(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $property = Property::published()->where('public_id', strtolower($id))->with('owner')->firstOrFail();
        $pref = $property->contact_pref;

        if ($pref === 'chat') {
            return response()->json(['message' => 'This owner prefers in-app chat. Send an enquiry to start a conversation.', 'contact_pref' => 'chat'], 403);
        }
        abort_if(Block::between($user->id, $property->user_id), 403, 'You can\'t contact this owner.');

        $isOwner = $user->id === $property->user_id;
        if (! $isOwner) {
            $key = 'contact-reveals:'.$user->id.':'.now()->toDateString();
            $already = Cache::get("contact-revealed:{$user->id}:{$property->id}");
            if (! $already) {
                Cache::add($key, 0, now()->endOfDay());
                if (Cache::increment($key) > self::DAILY_LIMIT) {
                    return response()->json(['message' => 'Daily contact limit reached. Use chat or try again tomorrow.'], 429);
                }
                Cache::put("contact-revealed:{$user->id}:{$property->id}", 1, now()->addDay());
                PropertyStats::bump($property, 'contact_reveals');
                AuditLogger::log('listing.contact_revealed', $property);
            }
        }

        $phone = $property->owner->phone; // 91XXXXXXXXXX
        $text = rawurlencode("Hi, I saw your listing \"{$property->title}\" on ".config('rentmatch.brand').'. Is it still available?');

        return response()->json(['data' => [
            'contact_pref' => $pref,
            'phone' => in_array($pref, ['call', 'all'], true) ? '+'.$phone : null,
            'whatsapp_url' => in_array($pref, ['whatsapp', 'all'], true) ? "https://wa.me/{$phone}?text={$text}" : null,
            'safety_tip' => 'Never pay a token amount or deposit before visiting the property and meeting the owner.',
        ]]);
    }
}
