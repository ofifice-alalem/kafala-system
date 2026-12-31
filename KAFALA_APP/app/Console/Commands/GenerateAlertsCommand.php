<?php

namespace App\Console\Commands;

use App\Services\AlertGenerationService;
use Illuminate\Console\Command;

class GenerateAlertsCommand extends Command
{
    protected $signature = 'kafala:generate-alerts';

    protected $description = 'Generate idempotent age-transition and sponsorship-end alerts (S4).';

    public function handle(AlertGenerationService $service): int
    {
        $result = $service->generate();

        $this->info("Alerts generation finished: created={$result['created']}, skipped={$result['skipped']}");

        return self::SUCCESS;
    }
}
