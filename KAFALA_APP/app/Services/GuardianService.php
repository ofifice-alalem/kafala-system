<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Orphan;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GuardianService
{
    /**
     * Atomically assign the first guardian or replace the current guardian
     * while preserving complete historical date ranges (BR-04).
     *
     * @param  array<string, mixed>  $data
     */
    public function assignOrReplace(
        Orphan $orphan,
        array $data,
        ?int $actorId = null,
        ?string $ipAddress = null,
    ): Guardian {
        return DB::transaction(function () use ($orphan, $data, $actorId, $ipAddress): Guardian {
            $lockedOrphan = Orphan::query()
                ->whereKey($orphan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newFrom = CarbonImmutable::parse((string) $data['effective_from'])->startOfDay();

            $current = Guardian::query()
                ->where('orphan_id', $lockedOrphan->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();

            $isReplacement = $current !== null;

            if ($current !== null) {
                $oldFrom = CarbonImmutable::parse($current->effective_from->format('Y-m-d'))->startOfDay();

                if ($newFrom->lessThan($oldFrom)) {
                    throw ValidationException::withMessages([
                        'effective_from' => 'تاريخ بداية المسؤول الجديد لا يمكن أن يسبق تاريخ بداية المسؤول الحالي.',
                    ]);
                }

                $effectiveTo = $newFrom->greaterThan($oldFrom)
                    ? $newFrom->subDay()
                    : $newFrom;

                $oldValues = $current->only(['id', 'orphan_id', 'is_current', 'effective_from', 'effective_to']);

                // Close previous current guardian BEFORE creating replacement to satisfy UNIQUE (orphan_id, active_guardian_key).
                $current->forceFill([
                    'is_current' => false,
                    'effective_to' => $effectiveTo->format('Y-m-d'),
                ])->save();

                AuditLogger::log(
                    action: 'guardian.closed',
                    entityType: 'guardian',
                    entityId: $current->id,
                    oldValues: $oldValues,
                    newValues: $current->only(['id', 'orphan_id', 'is_current', 'effective_from', 'effective_to']),
                    reason: $data['notes'] ?? null,
                    userId: $actorId,
                    ipAddress: $ipAddress,
                );
            }

            $guardian = Guardian::create([
                'orphan_id' => $lockedOrphan->id,
                'full_name' => $data['full_name'],
                'relationship' => $data['relationship'],
                'national_id' => $data['national_id'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'effective_from' => $newFrom->format('Y-m-d'),
                'effective_to' => null,
                'is_current' => true,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::log(
                action: $isReplacement ? 'guardian.replaced' : 'guardian.assigned',
                entityType: 'guardian',
                entityId: $guardian->id,
                oldValues: $isReplacement ? ['previous_guardian_id' => $current->id] : null,
                newValues: [
                    'orphan_id' => $lockedOrphan->id,
                    'full_name' => $guardian->full_name,
                    'relationship' => $guardian->relationship,
                    'effective_from' => $newFrom->format('Y-m-d'),
                    'is_current' => true,
                ],
                reason: $data['notes'] ?? null,
                userId: $actorId,
                ipAddress: $ipAddress,
            );

            return $guardian;
        });
    }
}
