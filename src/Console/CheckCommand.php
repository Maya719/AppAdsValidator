<?php

namespace Maya719\AppAds\Console;

use Illuminate\Console\Command;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Validation\Validator;

class CheckCommand extends Command
{
    protected $signature = 'app-ads:check';

    protected $description = 'Check the app-ads.txt setup (static file, API token, entry warnings)';

    public function handle(AppAdsManager $manager, Validator $validator): int
    {
        $problems = 0;

        if (is_file(public_path('app-ads.txt'))) {
            $this->warn('public/app-ads.txt exists: the web server serves it instead of the database. Run app-ads:import, then remove it.');
            $problems++;
        }

        if ((string) config('app-ads.api.token') === '') {
            $this->warn('APP_ADS_API_TOKEN is not set: the management API rejects every request.');
            $problems++;
        }

        $store = config('app-ads.cache.store') ?? config('cache.default');
        $driver = config("cache.stores.{$store}.driver");
        if (in_array($driver, ['database', 'array', 'null'], true)) {
            $this->warn("The app-ads cache uses the \"{$driver}\" driver, so the file can't be served from cache while the database is down. Set APP_ADS_CACHE_STORE to a shared store such as redis.");
            $problems++;
        }

        foreach ($validator->validate($manager->currentContent())->warnings as $issue) {
            $this->warn("line {$issue->line}: {$issue->message}");
            $problems++;
        }

        if ($problems === 0) {
            $this->info('app-ads.txt setup looks good.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
