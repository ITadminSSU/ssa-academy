<?php

namespace App\Console\Commands;

use App\Support\PortalStudentProgressFeed;
use Illuminate\Console\Command;

class RefreshPortalStudentProgressFeedCommand extends Command
{
    protected $signature = 'student-progress:refresh-portal-feed';

    protected $description = 'Refresh the cached student progress list for the portal feed';

    public function handle(PortalStudentProgressFeed $feed): int
    {
        $payload = $feed->refresh();

        $this->info('Prepared '.count($payload['students']).' student progress rows.');

        return self::SUCCESS;
    }
}
