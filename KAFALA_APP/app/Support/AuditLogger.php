<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * Lowercase keys stripped recursively from old_values / new_values.
     *
     * @var array<int, string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'secret',
        'api_key',
        'authorization',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function log(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null,
        int|null|false $userId = false,
        string|null|false $ipAddress = false,
    ): AuditLog {
        $resolvedUserId = $userId === false ? Auth::id() : $userId;
        $resolvedIp = $ipAddress === false ? (app()->runningInConsole() ? null : request()?->ip()) : $ipAddress;

        return AuditLog::create([
            'user_id' => $resolvedUserId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => self::sanitize($oldValues),
            'new_values' => self::sanitize($newValues),
            'reason' => $reason,
            'ip_address' => $resolvedIp,
        ]);
    }

    /**
     * @param  array<mixed>|null  $values
     * @return array<mixed>|null
     */
    public static function sanitize(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::sanitize($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
