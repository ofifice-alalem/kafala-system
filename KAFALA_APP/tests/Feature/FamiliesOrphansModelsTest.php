<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Orphan;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class FamiliesOrphansModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_family_and_orphan_codes_are_auto_generated_and_unique(): void
    {
        $family = Family::factory()->create();
        $orphan1 = Orphan::factory()->create(['family_id' => $family->id]);
        $orphan2 = Orphan::factory()->create(['family_id' => $family->id]);

        $this->assertMatchesRegularExpression('/^FAM-\d{4,}$/', $family->family_code);
        $this->assertMatchesRegularExpression('/^ORP-\d{4,}$/', $orphan1->orphan_code);
        $this->assertMatchesRegularExpression('/^ORP-\d{4,}$/', $orphan2->orphan_code);
        $this->assertNotSame($orphan1->orphan_code, $orphan2->orphan_code);
    }

    public function test_family_code_and_orphan_code_are_immutable_on_update(): void
    {
        $family = Family::factory()->create();
        $orphan = Orphan::factory()->create(['family_id' => $family->id]);

        try {
            $family->update(['family_code' => 'FAM-9999']);
            $this->fail('Expected LogicException when updating family_code.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->assertNotSame('FAM-9999', $family->fresh()->family_code);

        $this->expectException(LogicException::class);
        $orphan->update(['orphan_code' => 'ORP-9999']);
    }

    public function test_relationships_and_dynamic_age_work_correctly(): void
    {
        $family = Family::factory()->create(['members_count' => 5, 'orphan_type' => 'both_parents_deceased']);
        $orphan = Orphan::factory()->create([
            'family_id' => $family->id,
            'birth_date' => now()->subYears(10)->subDays(5)->format('Y-m-d'),
            'is_foreign' => true,
            'birth_order' => 2,
        ]);

        $historical = Guardian::factory()->historical()->create(['orphan_id' => $orphan->id]);
        $current = Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);

        $this->assertSame(10, $orphan->age);
        $this->assertSame('both_parents_deceased', $orphan->family->orphan_type);
        $this->assertTrue($family->orphans->contains($orphan));
        $this->assertSame($family->id, $orphan->family->id);
        $this->assertCount(2, $orphan->guardians);
        $this->assertSame($current->id, $orphan->currentGuardian->id);
        $this->assertSame($orphan->id, $historical->orphan->id);
    }

    public function test_database_prevents_two_current_guardians_for_same_orphan(): void
    {
        $orphan = Orphan::factory()->create();
        Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);

        $this->expectException(QueryException::class);
        Guardian::factory()->create(['orphan_id' => $orphan->id, 'is_current' => true]);
    }
}
