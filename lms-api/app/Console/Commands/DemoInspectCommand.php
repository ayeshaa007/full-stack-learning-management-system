<?php

namespace App\Console\Commands;

use App\Support\DemoPortfolioReport;
use Illuminate\Console\Command;

class DemoInspectCommand extends Command
{
    protected $signature = 'demo:inspect';

    protected $description = 'Inspect persisted counts before or after seeding the public portfolio demo data';

    public function handle(): int
    {
        $this->line(json_encode(
            DemoPortfolioReport::snapshot(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
        ));

        return self::SUCCESS;
    }
}
