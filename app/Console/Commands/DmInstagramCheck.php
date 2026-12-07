<?php

namespace App\Console\Commands;

use App\Http\Middleware\SendDmInstagramAlertDaily;
use App\Support\DmInstagram;
use Illuminate\Console\Command;

class DmInstagramCheck extends Command
{
    protected $signature = 'instagram:dm-check {--force : Send even if today\'s alert already went}';

    protected $description = 'Tell account managers which DM clients have no working Instagram connection';

    public function handle(): int
    {
        if (! $this->option('force') && ! SendDmInstagramAlertDaily::claimToday()) {
            $this->info('Already sent today.');

            return self::SUCCESS;
        }

        $count = DmInstagram::alert();
        $this->info($count === 0 ? 'Every DM client is connected.' : "{$count} DM client(s) not connected; alert sent.");

        return self::SUCCESS;
    }
}
