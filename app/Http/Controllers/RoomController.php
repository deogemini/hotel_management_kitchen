<?php

namespace App\Http\Controllers;

use App\Models\Lodge;
use App\Models\Room;
use App\Models\RoomImage;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoomController extends Controller
{
    public function index(Request $request)
    {
        $rooms = Room::with(['images', 'lodge', 'performedBy', 'bookings' => fn ($query) => $query->latest('updated_at')])
            ->when(! $this->canSeeAllLodges(), fn ($query) => $query->where('lodge_id', auth()->user()?->lodge_id))
            ->when($this->canSeeAllLodges() && $request->lodge_id, fn ($query, $lodgeId) => $query->where('lodge_id', $lodgeId))
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->when($request->room_type, fn ($query, $type) => $query->where('room_type', $type))
            ->orderBy('room_number')
            ->get();

        return view('rooms.index', ['rooms' => $rooms, 'lodges' => Lodge::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('rooms.create', ['room' => new Room(), 'lodges' => Lodge::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['lodge_id'] = $this->selectedLodgeId($request);
        $data['features'] = $request->input('features', []);
        $data['created_by'] = auth()->id();

        $room = Room::create($data);
        $this->storeImages($request, $room);
        AuditService::log('room.create', $room, $room->getAttributes());

        return redirect()->route('rooms.index')->with('success', 'Room created successfully.');
    }

    public function show(Room $room)
    {
        $room->load('images', 'performedBy', 'bookings.guest');

        return view('rooms.show', compact('room'));
    }

    public function edit(Room $room)
    {
        return view('rooms.edit', ['room' => $room, 'lodges' => Lodge::orderBy('name')->get()]);
    }

    public function update(Request $request, Room $room)
    {
        $data = $this->validated($request, $room);
        $data['lodge_id'] = $this->selectedLodgeId($request, $room);
        $data['features'] = $request->input('features', []);
        $original = $room->getOriginal();

        $room->update($data);
        $this->storeImages($request, $room);
        AuditService::log('room.update', $room, ['from' => $original, 'to' => $room->getAttributes()]);

        return redirect()->route('rooms.index')->with('success', 'Room updated successfully.');
    }

    public function destroy(Room $room)
    {
        if ($room->bookings()->whereIn('status', ['Confirmed', 'Checked In'])->exists()) {
            return back()->withErrors(['room' => 'Room has active bookings and cannot be deleted.']);
        }

        $room->delete();
        AuditService::log('room.delete', $room, ['deleted' => true]);

        return redirect()->route('rooms.index')->with('success', 'Room deleted successfully.');
    }

    private function validated(Request $request, ?Room $room = null): array
    {
        return $request->validate([
            // Room numbers are unique per hotel (lodge); the presence verifier
            // also restricts the check to the active tenant.
            'room_number' => ['required', 'string', 'max:50', Rule::unique('rooms', 'room_number')
                ->where('lodge_id', $this->selectedLodgeId($request, $room))
                ->ignore($room?->id)],
            'lodge_id' => [$this->canSeeAllLodges() ? 'required' : 'nullable', 'exists:lodges,id'],
            'room_type' => ['required', 'in:'.implode(',', Room::TYPES)],
            'price_per_night' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:'.implode(',', Room::STATUSES)],
            'features' => ['nullable', 'array'],
            'features.*' => ['in:'.implode(',', Room::FEATURES)],
            'description' => ['nullable', 'string'],
            'public_bed_type' => ['nullable', 'string', 'max:120'],
            'public_capacity' => ['nullable', 'integer', 'min:1', 'max:40'],
            'public_tax_included' => ['nullable', 'boolean'],
            'public_breakfast_included' => ['nullable', 'boolean'],
            'images.*' => ['nullable', 'image', 'max:4096'],
        ]);
    }

    private function storeImages(Request $request, Room $room): void
    {
        foreach ($request->file('images', []) as $image) {
            RoomImage::create([
                'room_id' => $room->id,
                'image_path' => $image->store('room-images', 'public'),
                'is_primary' => ! $room->images()->exists(),
            ]);
        }
    }

    private function canSeeAllLodges(): bool
    {
        return auth()->user()?->hasRole('hotel_manager') ?? false;
    }

    private function selectedLodgeId(Request $request, ?Room $room = null): ?int
    {
        if ($this->canSeeAllLodges()) {
            return (int) $request->input('lodge_id', $room?->lodge_id ?: auth()->user()?->lodge_id);
        }

        return auth()->user()?->lodge_id;
    }
}
