<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ServiceSlot;
use App\Services\EntityService;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function __construct(private EntityService $service) {}

    /** Open slots with remaining capacity, for the faithful booking screen. */
    public function availability(Request $request)
    {
        $data = $request->validate([
            'unit_id' => 'required|uuid', 'service_type_id' => 'nullable|uuid',
            'from' => 'nullable|date', 'to' => 'nullable|date',
        ]);
        $from = $data['from'] ?? now()->toDateString();
        $to = $data['to'] ?? now()->addDays(60)->toDateString();

        return ServiceSlot::where('unit_id', $data['unit_id'])->where('is_open', true)
            ->whereBetween('date', [$from, $to])
            ->when($data['service_type_id'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('service_type_id', $t)->orWhereNull('service_type_id')))
            ->orderBy('date')->orderBy('start_time')->get()
            ->map(fn ($s) => $s->toSyncArray() + ['remaining' => max(0, $s->capacity - $s->bookedCount())])
            ->filter(fn ($s) => $s['remaining'] > 0)->values();
    }

    /** Office workflow: approve | decline | reschedule | complete | cancel */
    public function transition(Request $request, Booking $booking, string $action)
    {
        $map = ['approve' => 'approved', 'decline' => 'declined', 'reschedule' => 'rescheduled', 'complete' => 'completed', 'cancel' => 'cancelled'];
        abort_unless(isset($map[$action]), 404);
        $data = $request->validate([
            'scheduled_at' => ($action === 'approve' || $action === 'reschedule' ? 'required' : 'nullable').'|date',
            'officiant' => 'nullable|string|max:120',
            'office_notes' => 'nullable|string',
            'offering_amount' => 'nullable|numeric|min:0',
        ]);

        return $this->service->upsert($request->user(), 'bookings', $booking->id, array_filter($data, fn ($v) => $v !== null) + ['status' => $map[$action]])['record'];
    }
}
