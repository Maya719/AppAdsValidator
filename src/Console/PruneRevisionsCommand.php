<?php

namespace Maya719\AppAds\Console;

use Illuminate\Console\Command;
use Maya719\AppAds\Models\Revision;

class PruneRevisionsCommand extends Command
{
    protected $signature = 'app-ads:prune-revisions';

    protected $description = 'Delete old revisions beyond config("app-ads.revisions.keep")';

    public function handle(): int
    {
        $keep = config('app-ads.revisions.keep');

        if ($keep === null) {
            $this->info('app-ads.revisions.keep is not set, nothing pruned.');

            return self::SUCCESS;
        }

        $keep = max(1, (int) $keep);
        $cutoff = Revision::query()->orderByDesc('id')->skip($keep - 1)->value('id');

        $deleted = $cutoff === null ? 0 : Revision::query()->where('id', '<', $cutoff)->delete();
        $this->info("Pruned {$deleted} revision(s), kept the newest {$keep}.");

        return self::SUCCESS;
    }
}
