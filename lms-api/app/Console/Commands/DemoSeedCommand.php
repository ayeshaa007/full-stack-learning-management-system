<?php

namespace App\Console\Commands;

use App\Support\DemoPortfolioReport;
use Database\Seeders\DemoPortfolioSeeder;
use Illuminate\Console\Command;

class DemoSeedCommand extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Idempotently seed the reviewed public portfolio accounts, courses and sample activity';

    public function handle(): int
    {
        $before = DemoPortfolioReport::snapshot();

        $exitCode = $this->call('db:seed', [
            '--class' => DemoPortfolioSeeder::class,
            '--force' => true,
        ]);

        $after = DemoPortfolioReport::snapshot();

        $this->line(json_encode([
            'seederExitCode' => $exitCode,
            'created' => DemoPortfolioReport::delta($before, $after),
            'after' => $after,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $exitCode === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }
}
