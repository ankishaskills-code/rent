<?php

namespace App\Http\Controllers\Api\V1\Support;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Auth\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** POST /contact — the public "Contact us" form. Login is optional; a logged-in sender is linked to their account. */
class ContactMessageController extends Controller
{
    public function topics(): JsonResponse
    {
        return response()->json(['data' => collect(ContactMessage::TOPICS)->except('suggestion')->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'topic' => ['required', Rule::in(array_keys(\Illuminate\Support\Arr::except(ContactMessage::TOPICS, 'suggestion')))],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'website' => ['nullable', 'max:0'], // hidden field: bots fill it, people don't
        ], ['website.max' => 'Something went wrong. Please try again.']);

        $phone = PhoneNumber::normalize($data['phone']);
        abort_unless($phone, 422, 'Please enter a valid 10-digit mobile number.');

        $user = auth('sanctum')->user();
        $recent = ContactMessage::where('phone', $phone)->where('created_at', '>=', now()->subDay())->count();
        abort_if($recent >= 5, 429, 'You have sent several messages today. We will reply soon — or message us on WhatsApp.');

        ContactMessage::create([
            'user_id' => $user?->id,
            'name' => trim($data['name']),
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'topic' => $data['topic'],
            'message' => trim($data['message']),
        ]);

        return response()->json(['message' => 'Thanks! We got your message and will reply within 1 working day.'], 201);
    }

    /**
     * POST /suggestions — the suggestion box on the home and account screens. Anyone can send one;
     * a logged-in sender is linked to their account, a visitor may leave a phone number if they want a reply.
     */
    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'min:5', 'max:1000'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'source' => ['required', Rule::in(array_keys(ContactMessage::SOURCES))],
            'phone' => ['nullable', 'string', 'max:20'],
            'website' => ['nullable', 'max:0'],
        ], ['message.min' => 'Please write a little more.', 'website.max' => 'Something went wrong. Please try again.']);

        $user = auth('sanctum')->user();
        $phone = $user?->phone;
        if (! $user && filled($data['phone'] ?? null)) {
            $phone = PhoneNumber::normalize($data['phone']);
            abort_unless($phone, 422, 'Please enter a valid 10-digit mobile number, or leave it empty.');
        }

        // At most 5 suggestions a day from one account or network, so the inbox stays readable.
        $key = 'suggest:'.($user ? 'u'.$user->id : 'ip'.$request->ip()).':'.now()->toDateString();
        abort_if((int) \Illuminate\Support\Facades\Cache::get($key, 0) >= 5, 429, 'Thanks! You have sent several suggestions today. Please try again tomorrow.');
        \Illuminate\Support\Facades\Cache::put($key, (int) \Illuminate\Support\Facades\Cache::get($key, 0) + 1, now()->endOfDay());

        ContactMessage::create([
            'user_id' => $user?->id,
            'name' => $user?->name,
            'phone' => $phone,
            'topic' => 'suggestion',
            'message' => trim($data['message']),
            'rating' => $data['rating'] ?? null,
            'source' => $data['source'],
        ]);

        return response()->json(['message' => 'Thank you! Your suggestion helps us make RentMyGhar better.'], 201);
    }
}
