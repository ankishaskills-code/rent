<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlockController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $blocked = Block::where('blocker_id', $request->user()->id)->latest('id')->get();
        $users = User::whereIn('id', $blocked->pluck('blocked_id'))->get()->keyBy('id');

        return response()->json(['data' => $blocked->map(fn ($b) => [
            'user_id' => $b->blocked_id, 'display_name' => $users[$b->blocked_id]?->displayName(), 'blocked_at' => $b->created_at,
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        abort_if($data['user_id'] === $request->user()->id, 422, 'You can\'t block yourself.');
        $block = Block::firstOrCreate(['blocker_id' => $request->user()->id, 'blocked_id' => $data['user_id']]);
        if ($block->wasRecentlyCreated) {
            AuditLogger::log('user.blocked', $block, null, ['blocked_id' => $data['user_id']]);
        }

        return response()->json(['blocked' => true], $block->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $userId): JsonResponse
    {
        Block::where('blocker_id', $request->user()->id)->where('blocked_id', $userId)->delete();

        return response()->json(['blocked' => false]);
    }
}
