<?php

namespace Tests\Feature;

use App\Models\AgeBracket;
use App\Models\Role;
use App\Models\SponsorshipRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AgeBracketTrackTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        $role = Role::factory()->create([
            'permissions' => $permissions,
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
            'is_active' => true,
        ]);
    }

    public function test_index_returns_male_and_female_tracks_with_fallback_flag(): void
    {
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage']);

        $maleYoung = AgeBracket::create([
            'name' => 'صغرى ذكور',
            'min_age_years' => 0,
            'max_age_years' => 6,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => false,
        ]);
        $maleFallback = AgeBracket::create([
            'name' => 'الفئة العليا (ذكور)',
            'min_age_years' => 7,
            'max_age_years' => null,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);
        $femaleFallback = AgeBracket::create([
            'name' => 'الفئة العليا (إناث)',
            'min_age_years' => 0,
            'max_age_years' => null,
            'gender_scope' => 'female',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);

        $this->actingAs($actor)
            ->get('/age-brackets')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AgeBrackets/Index')
                ->has('maleTrack', 2)
                ->where('maleTrack.0.id', $maleYoung->id)
                ->where('maleTrack.0.is_fallback', false)
                ->where('maleTrack.1.id', $maleFallback->id)
                ->where('maleTrack.1.is_fallback', true)
                ->has('femaleTrack', 1)
                ->where('femaleTrack.0.id', $femaleFallback->id)
                ->where('femaleTrack.0.is_fallback', true)
            );
    }

    public function test_save_track_creates_and_updates_contiguous_segments_atomically(): void
    {
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage']);

        $young = AgeBracket::create([
            'name' => 'صغرى ذكور',
            'min_age_years' => 0,
            'max_age_years' => 6,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => false,
        ]);
        $fallback = AgeBracket::create([
            'name' => 'الفئة العليا (ذكور)',
            'min_age_years' => 7,
            'max_age_years' => null,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);

        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    [
                        'id' => $young->id,
                        'name' => 'صغرى ذكور',
                        'min_age_years' => 0,
                        'max_age_years' => 5,
                        'alert_months_before' => 3,
                        'ends_sponsorship_at_max' => false,
                        'is_fallback' => false,
                    ],
                    [
                        'id' => null,
                        'name' => 'متوسطة ذكور',
                        'min_age_years' => 6,
                        'max_age_years' => 11,
                        'alert_months_before' => 4,
                        'ends_sponsorship_at_max' => false,
                        'is_fallback' => false,
                    ],
                    [
                        'id' => $fallback->id,
                        'name' => 'الفئة العليا (ذكور)',
                        'min_age_years' => 12,
                        'max_age_years' => null,
                        'alert_months_before' => 3,
                        'ends_sponsorship_at_max' => false,
                        'is_fallback' => true,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('age_brackets', 3);
        $this->assertDatabaseHas('age_brackets', [
            'id' => $young->id,
            'min_age_years' => 0,
            'max_age_years' => 5,
        ]);
        $this->assertDatabaseHas('age_brackets', [
            'name' => 'متوسطة ذكور',
            'gender_scope' => 'male',
            'min_age_years' => 6,
            'max_age_years' => 11,
            'alert_months_before' => 4,
            'is_fallback' => false,
        ]);
        $this->assertDatabaseHas('age_brackets', [
            'id' => $fallback->id,
            'min_age_years' => 12,
            'max_age_years' => null,
            'is_fallback' => true,
        ]);
    }

    public function test_save_track_rejects_gaps_overlaps_and_nonzero_start(): void
    {
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage']);

        $fallback = AgeBracket::create([
            'name' => 'الفئة العليا (ذكور)',
            'min_age_years' => 0,
            'max_age_years' => null,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);

        // Gap: 0-6 then 8-null
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    ['id' => null, 'name' => 'صغرى', 'min_age_years' => 0, 'max_age_years' => 6, 'is_fallback' => false],
                    ['id' => $fallback->id, 'name' => 'الفئة العليا (ذكور)', 'min_age_years' => 8, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');

        // Overlap: 0-6 then 6-null
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    ['id' => null, 'name' => 'صغرى', 'min_age_years' => 0, 'max_age_years' => 6, 'is_fallback' => false],
                    ['id' => $fallback->id, 'name' => 'الفئة العليا (ذكور)', 'min_age_years' => 6, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');

        // Non-zero start: 1-null
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    ['id' => $fallback->id, 'name' => 'الفئة العليا (ذكور)', 'min_age_years' => 1, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');
    }

    public function test_save_track_rejects_missing_or_bounded_fallback_and_removing_protected_fallback(): void
    {
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage']);

        $fallback = AgeBracket::create([
            'name' => 'الفئة العليا (إناث)',
            'min_age_years' => 0,
            'max_age_years' => null,
            'gender_scope' => 'female',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);

        // Bounded fallback
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/female', [
                'segments' => [
                    ['id' => $fallback->id, 'name' => 'الفئة العليا (إناث)', 'min_age_years' => 0, 'max_age_years' => 18, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');

        // Replacing protected fallback with new null-id fallback
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/female', [
                'segments' => [
                    ['id' => null, 'name' => 'بديل', 'min_age_years' => 0, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');
    }

    public function test_save_track_protects_referenced_bracket_from_deletion_and_allows_unreferenced_deletion(): void
    {
        $actor = $this->userWithPermissions(['age_brackets.view', 'age_brackets.manage']);

        $referenced = AgeBracket::create([
            'name' => 'فئة مرتبطة بتسعيرة',
            'min_age_years' => 0,
            'max_age_years' => 6,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => false,
        ]);
        $unreferenced = AgeBracket::create([
            'name' => 'فئة فارغة',
            'min_age_years' => 7,
            'max_age_years' => 12,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => false,
        ]);
        $fallback = AgeBracket::create([
            'name' => 'الفئة العليا (ذكور)',
            'min_age_years' => 13,
            'max_age_years' => null,
            'gender_scope' => 'male',
            'ends_sponsorship_at_max' => false,
            'alert_months_before' => 3,
            'is_active' => true,
            'is_fallback' => true,
        ]);

        SponsorshipRate::create([
            'age_bracket_id' => $referenced->id,
            'total_amount' => '150.00',
            'orphan_share' => '130.00',
            'association_share' => '20.00',
            'effective_from' => '2027-01-01',
            'created_by' => $actor->id,
        ]);

        // Removing unreferenced succeeds
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    ['id' => $referenced->id, 'name' => $referenced->name, 'min_age_years' => 0, 'max_age_years' => 6, 'is_fallback' => false],
                    ['id' => $fallback->id, 'name' => $fallback->name, 'min_age_years' => 7, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('age_brackets', ['id' => $unreferenced->id]);

        // Removing referenced fails validation
        $this->actingAs($actor)
            ->post('/age-brackets/tracks/male', [
                'segments' => [
                    ['id' => $fallback->id, 'name' => $fallback->name, 'min_age_years' => 0, 'max_age_years' => null, 'is_fallback' => true],
                ],
            ])
            ->assertSessionHasErrors('segments');

        $this->assertDatabaseHas('age_brackets', ['id' => $referenced->id]);
    }
}
