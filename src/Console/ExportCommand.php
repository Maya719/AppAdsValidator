<?php

namespace Maya719\AppAds\Console;

use Illuminate\Console\Command;
use Maya719\AppAds\AppAdsManager;

class ExportCommand extends Command
{
    protected $signature = 'app-ads:export {path : Where to write the file (a backup copy, not the served file)}';

    protected $description = 'Write the stored app-ads.txt to a file as a manual backup';

    public function handle(AppAdsManager $manager): int
    {
        $path = (string) $this->argument('path');
        $content = $manager->currentContent();

        if (file_put_contents($path, $content) === false) {
            $this->error("Could not write {$path}");

            return self::FAILURE;
        }

        $manager->refreshCache();
        $this->info('Exported '.substr_count($content, "\n")." lines to {$path}.");

        return self::SUCCESS;
    }
}
