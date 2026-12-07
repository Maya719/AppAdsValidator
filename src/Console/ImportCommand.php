<?php

namespace Maya719\AppAds\Console;

use Illuminate\Console\Command;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\EmptyFileRefused;
use Maya719\AppAds\Exceptions\ValidationFailed;
use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Parsing\Issue;

class ImportCommand extends Command
{
    protected $signature = 'app-ads:import
        {path=public/app-ads.txt : File to import (relative paths resolve from the project root)}
        {--force : Save lines that break a provider rule, as warnings}
        {--dry-run : Show what would change without saving}';

    protected $description = 'Import an app-ads.txt file into the database (same rules as the API save)';

    public function handle(AppAdsManager $manager): int
    {
        $path = $this->resolvePath((string) $this->argument('path'));

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && Entry::query()->exists()
            && ! $this->confirm('This replaces the current app-ads.txt. Continue?', false)) {
            $this->warn('Import cancelled.');

            return self::FAILURE;
        }

        try {
            $result = $manager->save(
                (string) file_get_contents($path),
                force: (bool) $this->option('force'),
                dryRun: $dryRun,
                source: 'import',
            );
        } catch (ValidationFailed $e) {
            $this->error('The file has errors; nothing was imported.');
            foreach ($e->result->errors as $issue) {
                $this->line("  line {$issue->line}: {$issue->message}  [{$issue->text}]");
            }

            return self::FAILURE;
        } catch (EmptyFileRefused $e) {
            $this->error('The file has no entries; nothing was imported.');

            return self::FAILURE;
        }

        $s = $result->summary;
        $this->info(($dryRun ? '[dry run] ' : '')
            ."{$s->added} added, {$s->restored} restored, {$s->removed} removed, {$s->unchanged} unchanged.");

        $shown = 20;
        foreach (array_slice($result->warnings, 0, $shown) as $issue) {
            /** @var Issue $issue */
            $this->warn("  line {$issue->line}: {$issue->message}");
        }
        if (count($result->warnings) > $shown) {
            $this->warn('  ...and '.(count($result->warnings) - $shown).' more warnings (run with --dry-run and the validate API to see all).');
        }

        if (! $dryRun && realpath($path) === realpath(public_path('app-ads.txt'))) {
            $this->warn('A static public/app-ads.txt is served by the web server instead of the database route.');
            if ($this->confirm('Rename it to app-ads.txt.bak?', true)) {
                rename($path, $path.'.bak');
                $this->info('Renamed to public/app-ads.txt.bak.');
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
