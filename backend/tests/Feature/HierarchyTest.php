<?php

namespace Tests\Feature;

use App\Models\OrgUnit;
use Tests\TestCase;

class HierarchyTest extends TestCase
{
    public function test_paths_and_levels_are_maintained(): void
    {
        $this->buildHierarchy();

        $this->assertSame(1, $this->diocese->level);
        $this->assertSame(4, $this->churchA1->fresh()->level);
        $this->assertSame(
            [$this->diocese->id, $this->deanery->id, $this->parishA->id, $this->churchA1->id],
            $this->churchA1->fresh()->ancestorIds()
        );
        $this->assertEqualsCanonicalizing(
            [$this->parishA->id, $this->churchA1->id],
            $this->parishA->descendantIds()
        );
    }

    public function test_moving_a_unit_rewrites_descendant_paths(): void
    {
        $this->buildHierarchy();
        $deanery2 = OrgUnit::create(['name' => 'Deanery 2', 'parent_id' => $this->diocese->id]);

        $this->parishA->update(['parent_id' => $deanery2->id]);

        $this->assertStringStartsWith($deanery2->path, $this->churchA1->fresh()->path);
    }

    public function test_parish_admin_can_add_churches_only_inside_their_parish(): void
    {
        $this->buildHierarchy();
        $admin = $this->userWithRole($this->parishA, 'admin');

        $ok = $this->mutation('org_units', ['name' => 'New Outstation', 'parent_id' => $this->parishA->id]);
        $denied = $this->mutation('org_units', ['name' => 'Intruder', 'parent_id' => $this->parishB->id]);
        $tooDeep = $this->mutation('org_units', ['name' => 'Level 5', 'parent_id' => $this->churchA1->id]);

        $results = $this->push($admin, [$ok, $denied, $tooDeep])->assertOk()->json('results');

        $this->assertSame('applied', $results[0]['status']);
        $this->assertSame('forbidden', $results[1]['status']);
        $this->assertSame('invalid', $results[2]['status']);
        $this->assertSame(4, OrgUnit::find($ok['record_id'])->level);
    }
}
