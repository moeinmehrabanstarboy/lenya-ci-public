<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class PrunePlatformMissionEvidence extends Command
{
    protected $signature = 'platform-missions:prune-evidence {--limit=500} {--dry-run : Inspect expired evidence without deleting files or changing records} {--force : Confirm permanent evidence deletion after retention approval}';

    protected $description = 'Compatibility alias for the reviewed platform mission evidence retention command';

    public function handle(): int
    {
        $options = [
            '--limit' => (int) $this->option('limit'),
        ];

        if ($this->option('dry-run')) {
            $options['--dry-run'] = true;
        }

        if ($this->option('force')) {
            $options['--force'] = true;
        }

        return $this->call('platform-missions:purge-expired-evidence', $options);
    }
}
