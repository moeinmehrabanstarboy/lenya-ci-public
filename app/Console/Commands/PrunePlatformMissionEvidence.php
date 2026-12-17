<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;

final class PrunePlatformMissionEvidence extends Command
{
    protected $signature = 'platform-missions:prune-evidence {--limit=500}';

    protected $description = 'Compatibility alias for the reviewed platform mission evidence retention command';

    public function handle(): int
    {
        return $this->call('platform-missions:purge-expired-evidence', [
            '--limit' => (int) $this->option('limit'),
        ]);
    }
}
