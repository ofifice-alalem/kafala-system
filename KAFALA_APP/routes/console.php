<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Note: with cache.default=file, withoutOverlapping() guards a single server only.
// The database UNIQUE index (alerts_active_unique_key) is the final cross-process safeguard.
Schedule::command('kafala:generate-alerts')->daily()->withoutOverlapping();
