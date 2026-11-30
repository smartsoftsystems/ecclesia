<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ServiceSlot;
use App\Models\ServiceType;
use App\Services\LiturgicalCalendar;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BookingAndPastoralTest extends TestCase
{
    private function confessionSetup(int $capacity = 1): array
    {
        $this->buildHierarchy();
        $type = ServiceType::create(['unit_id' => $this->parishA->id, 'name' => 'Confession', 'requires_slot' => true]);
        $slot = ServiceSlot::create(['unit_id' => $this->parishA->id, 'service_type_id' => $type->id, 'date' => now()->addDays(2)->toDateString(),
            'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => $capacity]);

        return [$type, $slot];
    }

    public function test_faithful_can_request_but_not_approve_a_booking(): void
    {
        [$type, $slot] = $this->confessionSetup();
        $faithful = $this->userWithRole($this->churchA1, 'member');

        $create = $this->mutation('bookings', ['unit_id' => $this->parishA->id, 'service_type_id' => $type->id, 'slot_id' => $slot->id, 'requester_name' => 'Lucy', 'status' => 'pending']);
        $r = $this->push($faithful, [$create])->json('results.0');
        $this->assertSame('applied', $r['status']);
        $this->assertSame($faithful->id, Booking::first()->requested_by);
        $this->assertStringStartsWith('BK-', Booking::first()->booking_no);

        $approve = $this->mutation('bookings', ['status' => 'approved'], $create['record_id']);
        $this->assertSame('forbidden', $this->push($faithful, [$approve])->json('results.0.status'));

        $cancel = $this->mutation('bookings', ['status' => 'cancelled'], $create['record_id']);
        $this->assertSame('applied', $this->push($faithful, [$cancel])->json('results.0.status'));

        // The requester sees their own booking in their pull, other people's are hidden.
        $this->assertArrayHasKey($create['record_id'], $this->pullAll($faithful)['changes']['bookings']);
    }

    public function test_slot_capacity_is_enforced_and_office_can_approve(): void
    {
        [$type, $slot] = $this->confessionSetup(1);
        $f1 = $this->userWithRole($this->churchA1, 'member');
        $f2 = $this->userWithRole($this->churchA1, 'member');
        $priest = $this->userWithRole($this->parishA, 'priest');
        $payload = ['unit_id' => $this->parishA->id, 'service_type_id' => $type->id, 'slot_id' => $slot->id, 'requester_name' => 'X', 'status' => 'pending'];

        $first = $this->mutation('bookings', $payload);
        $this->assertSame('applied', $this->push($f1, [$first])->json('results.0.status'));
        $second = $this->push($f2, [$this->mutation('bookings', $payload)])->json('results.0');
        $this->assertSame('invalid', $second['status']);
        $this->assertArrayHasKey('slot_id', $second['errors']);

        $this->actingAs($priest, 'sanctum')
            ->postJson("/api/bookings/{$first['record_id']}/approve", ['scheduled_at' => now()->addDays(2)->setTime(9, 0)->toDateTimeString(), 'officiant' => 'Fr. John'])
            ->assertOk()->assertJsonPath('status', 'approved');
    }

    public function test_lead_time_is_enforced(): void
    {
        $this->buildHierarchy();
        $type = ServiceType::create(['unit_id' => $this->parishA->id, 'name' => 'Wedding', 'lead_time_days' => 90]);
        $f = $this->userWithRole($this->churchA1, 'member');
        $r = $this->push($f, [$this->mutation('bookings', ['unit_id' => $this->parishA->id, 'service_type_id' => $type->id,
            'requester_name' => 'Couple', 'preferred_date' => now()->addDays(10)->toDateString(), 'status' => 'pending'])])->json('results.0');

        $this->assertSame('invalid', $r['status']);
    }

    public function test_easter_and_cycles(): void
    {
        $this->assertSame('2024-03-31', LiturgicalCalendar::easter(2024)->toDateString());
        $this->assertSame('2025-04-20', LiturgicalCalendar::easter(2025)->toDateString());
        $this->assertSame('2026-04-05', LiturgicalCalendar::easter(2026)->toDateString());
        $this->assertSame('2027-03-28', LiturgicalCalendar::easter(2027)->toDateString());
        $this->assertSame('2026-11-29', LiturgicalCalendar::firstAdvent(2026)->toDateString());

        $cal = new LiturgicalCalendar;
        $this->assertSame('A', $cal->describe(CarbonImmutable::parse('2026-07-19'))['sunday_cycle']);
        $this->assertSame('B', $cal->describe(CarbonImmutable::parse('2026-12-06'))['sunday_cycle']);
        $this->assertSame('rose', $cal->describe(CarbonImmutable::parse('2026-12-13'))['color']);
        $this->assertSame('Pentecost Sunday', $cal->describe(CarbonImmutable::parse('2026-05-24'))['celebration']);
    }

    public function test_liturgy_endpoint_prefers_stored_days_with_readings(): void
    {
        $this->buildHierarchy();
        $user = $this->userWithRole($this->churchA1, 'member');
        \App\Models\LiturgicalDay::create(['date' => '2026-12-06', 'season' => 'advent', 'celebration' => 'Second Sunday of Advent', 'gospel' => 'Mk 1:1-8']);

        $days = $this->actingAs($user, 'sanctum')->getJson('/api/liturgy?from=2026-12-05&to=2026-12-07')->assertOk()->json();

        $this->assertCount(3, $days);
        $this->assertSame('computed', $days[0]['source']);
        $this->assertSame('stored', $days[1]['source']);
        $this->assertSame('Mk 1:1-8', $days[1]['gospel']);
    }
}
