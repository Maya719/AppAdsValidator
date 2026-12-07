<?php

namespace Maya719\AppAds\Console;

use Illuminate\Console\Command;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\EmptyFileRefused;

class ImportCommand extends Command
{
    protected $signature = 'app-ads:import
        {path=public/app-ads.txt : File to import (relative paths resolve from the project root)}';

    protected $description = 'Import an app-ads.txt file into the database exactly as it is';

    public function handle(AppAdsManager $manager): int
    {
        $path = $this->resolvePath((string) $this->argument('path'));

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        if ($manager->currentContent() !== ''
            && ! $this->confirm('This replaces the current app-ads.txt. Continue?', false)) {
            $this->warn('Import cancelled.');

            return self::FAILURE;
        }

        try {
            $result = $manager->save((string) file_get_contents($path), source: 'import');
        } catch (EmptyFileRefused) {
            $this->error('The file has no entries; nothing was imported.');

            return self::FAILURE;
        }

        $this->info("Imported {$result->entriesCount} entries as revision #{$result->revisionId}.");

        if (realpath($path) === realpath(public_path('app-ads.txt'))) {
            $this->warn('A static public/app-ads.txt is served by the web server instead of the database route.');
            if ($this->confirm('Rename it to app-ads.txt.bak?', true)) {
                rename($path, $path.'.bak');
                $this->info('Renamed to public/app-ads.txt.bak. Remove public/app-ads.txt from git too, or the next deploy brings it back.');
            }
        }

        return self::SUCCESS;
    }

    private function resolvePath(string $path): string
    {
        $absolute = str_starts_with($path, '/') || str_starts_with($path, '\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path);

        return $absolute ? $path : base_path($path);
    }
}
