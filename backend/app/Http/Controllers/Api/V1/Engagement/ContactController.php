<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\ContactUnlock;
use App\Models\Property;
use App\Models\User;
use App\Services\Engagement\ContactAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Owner contact details (phone, WhatsApp, exact address and map pin) are shown only to a registered tenant who has
 * unlocked the listing — with a free unlock or a tenant-plan credit. See ContactAccess.
 */
class ContactController extends Controller
{
    public function __construct(private ContactAccess $access) {}

    /** GET /properties/{id}/contact — is it unlocked for me? Details if so. Never spends anything. */
    public function show(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $property = $this->find($id);
        $unlocked = $this->access->isUnlocked($user, $property);

        return response()->json(['data' => [
            'unlocked' => $unlocked,
            'contact' => $unlocked ? $this->details($property) : null,
            'access' => $this->access->status($user),
        ]]);
    }

    /** POST /properties/{id}/contact — unlock (free unlock first, then a plan credit) and return the details. */
    public function reveal(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $property = $this->find($id);
        abort_if(Block::between($user->id, $property->user_id), 403, 'You can\'t contact this owner.');

        $source = 'owner';
        if ($user->id !== $property->user_id) {
            $source = $this->access->unlock($user, $property)->source;
        }

        return response()->json(['data' => [
            'unlocked' => true,
            'used' => $source,
            'contact' => $this->details($property),
            'access' => $this->access->status($user),
        ]]);
    }

    /** GET /me/contact-access — free unlocks and plan credits left, plus listings I've unlocked. */
    public function access(Request $request): JsonResponse
    {
        $user = $request->user();
        $unlocks = ContactUnlock::where('user_id', $user->id)->latest('id')->limit(100)
            ->with(['property' => fn ($q) => $q->withTrashed()->with('locality', 'city')])->get();

        return response()->json(['data' => $this->access->status($user) + [
            'unlocked' => $unlocks->filter->property->map(fn ($u) => [
                'id' => $u->property->public_id, 'title' => $u->property->title,
                'url_path' => $u->property->publicPath(), 'locality' => $u->property->locality?->name,
                'is_live' => $u->property->status === Property::ACTIVE && ! $u->property->trashed(),
                'source' => $u->source, 'unlocked_at' => $u->created_at,
            ])->values(),
        ]]);
    }

    private function find(string $id): Property
    {
        return Property::published()->where('public_id', strtolower($id))->with('owner', 'locality', 'city')->firstOrFail();
    }

    private function details(Property $property): array
    {
        /** @var User $owner */
        $owner = $property->owner;
        $pref = $property->contact_pref;
        $phone = $owner->phone; // 91XXXXXXXXXX
        $text = rawurlencode("Hi, I saw your listing \"{$property->title}\" on ".config('rentmatch.brand').'. Is it still available?');
        $canCall = in_array($pref, ['call', 'all'], true);
        $canWhatsapp = in_array($pref, ['whatsapp', 'all'], true);

        return [
            'owner_name' => $owner->name ?: $owner->displayName(),
            'contact_pref' => $pref,
            'phone' => $canCall ? '+'.$phone : null,
            'whatsapp_url' => $canWhatsapp ? "https://wa.me/{$phone}?text={$text}" : null,
            'chat_only_note' => ! $canCall && ! $canWhatsapp ? 'This owner prefers in-app chat. Numbers you exchange in chat are now visible.' : null,
            'address' => $property->address,
            'locality' => $property->locality?->name,
            'city' => $property->city?->name,
            'location' => $property->lat !== null ? ['lat' => (float) $property->lat, 'lng' => (float) $property->lng] : null,
            'safety_tip' => 'Never pay a token amount or deposit before visiting the property and meeting the owner.',
        ];
    }
}
