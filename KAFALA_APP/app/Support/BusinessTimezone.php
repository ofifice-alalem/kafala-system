<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

class BusinessTimezone
{
    public static function get(): DateTimeZone
    {
        $configured = config('app.business_timezone');

        if (! is_string($configured) || trim($configured) === '') {
            throw new InvalidArgumentException('Invalid business timezone configuration: app.business_timezone must be a non-empty IANA timezone identifier.');
        }

        try {
            return new DateTimeZone(trim($configured));
        } catch (Throwable $e) {
            throw new InvalidArgumentException("Invalid business timezone configuration: '{$configured}' is not a valid timezone identifier.", 0, $e);
        }
    }

    public static function name(): string
    {
        return self::get()->getName();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::get());
    }
}
