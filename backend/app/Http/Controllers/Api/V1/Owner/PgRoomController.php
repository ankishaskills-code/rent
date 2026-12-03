<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Models\PgRoom;
use App\Models\Property;
use App\Services\Audit\AuditLogger;
use App\Services\Pg\PgInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Rooms & beds for PG / hostel / co-living listings. Money in paise. */
class PgRoomController extends Controller
{
    public function __construct(private PgInventory $inventory) {}

    public function index(Request $request, Property $property): JsonResponse
    {
        $this->guard($property);

        return response()->json(['data' => $property->pgRooms->map(fn ($r) => $this->present($r)), 'meta' => $this->summary($property)]);
    }

    public function store(Request $request, Property $property): JsonResponse
    {
        $this->guard($property);
        $data = $request->validate($this->rules($property));
        abort_if($property->pgRooms()->count() >= 50, 422, 'A listing can have up to 50 room types.');

        $room = DB::transaction(function () use ($property, $data) {
            $room = $property->pgRooms()->create($this->withBeds($data));
            $this->inventory->sync($property->refresh());

            return $room;
        });

        return response()->json(['data' => $this->present($room), 'meta' => $this->summary($property->refresh())], 201);
    }

    public function update(Request $request, Property $property, PgRoom $room): JsonResponse
    {
        $this->guard($property, $room);
        $data = $request->validate($this->rules($property, $room, partial: true));

        DB::transaction(function () use ($property, $room, $data) {
            $room->fill($data);
            $room->fill($this->withBeds($room->only(['sharing', 'total_rooms', 'occupied_beds'])));
            if ($room->occupied_beds > $room->total_beds) {
                throw ValidationException::withMessages(['occupied_beds' => "Occupied beds can't exceed total beds ({$room->total_beds})."]);
            }
            $room->save();
            $this->inventory->sync($property->refresh());
        });

        return response()->json(['data' => $this->present($room->fresh()), 'meta' => $this->summary($property->refresh())]);
    }

    /** POST .../rooms/{room}/occupancy — { change: +1 | -1 } quick bed check-in / check-out. */
    public function occupancy(Request $request, Property $property, PgRoom $room): JsonResponse
    {
        $this->guard($property, $room);
        $change = (int) $request->validate(['change' => ['required', 'integer', 'between:-20,20', 'not_in:0']])['change'];

        DB::transaction(function () use ($property, $room, $change) {
            $locked = PgRoom::whereKey($room->id)->lockForUpdate()->first();
            $new = $locked->occupied_beds + $change;
            if ($new < 0 || $new > $locked->total_beds) {
                throw ValidationException::withMessages(['change' => "Occupancy must stay between 0 and {$locked->total_beds}."]);
            }
            $locked->update(['occupied_beds' => $new]);
            $this->inventory->sync($property->refresh());
        });
        AuditLogger::log('pg.occupancy_changed', $room, null, ['change' => $change]);

        return response()->json(['data' => $this->present($room->fresh()), 'meta' => $this->summary($property->refresh())]);
    }

    public function destroy(Request $request, Property $property, PgRoom $room): JsonResponse
    {
        $this->guard($property, $room);
        DB::transaction(function () use ($property, $room) {
            $room->delete();
            $this->inventory->sync($property->refresh());
        });

        return response()->json(['message' => 'Room removed.', 'meta' => $this->summary($property->refresh())]);
    }

    private function guard(Property $property, ?PgRoom $room = null): void
    {
        $this->authorize('update', $property);
        $property->loadMissing('category');
        abort_unless($property->hasRooms(), 422, 'Rooms can be added only to PG, hostel or co-living listings.');
        abort_if($room && $room->property_id !== $property->id, 404);
    }

    private function rules(Property $property, ?PgRoom $room = null, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return [
            'label' => [$req, 'string', 'max:50', Rule::unique('pg_rooms')->where('property_id', $property->id)->ignore($room?->id)],
            'sharing' => [$req, 'integer', 'between:1,12'],
            'total_rooms' => [$req, 'integer', 'between:1,200'],
            'occupied_beds' => ['sometimes', 'integer', 'min:0'],
            'rent_per_bed' => [$req, 'integer', 'between:50000,10000000'],
            'food_charges' => ['sometimes', 'integer', 'between:0,2000000'],
            'ac' => ['sometimes', 'boolean'],
            'attached_bathroom' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** total_beds is always derived: rooms × sharing. */
    private function withBeds(array $d): array
    {
        $d['total_beds'] = $d['sharing'] * $d['total_rooms'];
        if (($d['occupied_beds'] ?? 0) > $d['total_beds']) {
            throw ValidationException::withMessages(['occupied_beds' => "Occupied beds can't exceed total beds ({$d['total_beds']})."]);
        }

        return $d;
    }

    private function present(PgRoom $r): array
    {
        return $r->only(['id', 'label', 'sharing', 'total_rooms', 'total_beds', 'occupied_beds', 'rent_per_bed',
            'food_charges', 'ac', 'attached_bathroom', 'is_active']) + ['available_beds' => $r->availableBeds()];
    }

    private function summary(Property $p): array
    {
        return ['beds_total' => $p->beds_total, 'beds_available' => $p->beds_available, 'rent_from' => $p->rent];
    }
}
