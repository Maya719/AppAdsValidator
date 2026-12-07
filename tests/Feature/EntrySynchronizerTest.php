<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Parsing\Parser;
use Maya719\AppAds\Rendering\Renderer;
use Maya719\AppAds\Sync\EntrySynchronizer;
use Maya719\AppAds\Sync\SyncSummary;
use Maya719\AppAds\Tests\TestCase;

class EntrySynchronizerTest extends TestCase
{
    private const A = 'google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0';

    private const B = 'applovin.com, abc123, DIRECT';

    private const C = 'unity.com, 999, RESELLER';

    private function sync(string $content): SyncSummary
    {
        return (new EntrySynchronizer())->sync((new Parser())->parse($content)->lines);
    }

    public function test_inserts_into_empty_table(): void
    {
        $summary = $this->sync(self::A."\n".self::B."\n".self::C);

        $this->assertSame(3, $summary->added);
        $this->assertSame(0, $summary->removed);
        $this->assertSame(3, Entry::count());
        $this->assertSame([0, 1, 2], Entry::orderBy('position')->pluck('position')->all());
        $this->assertSame('google.com|pub-1234567890123456|DIRECT', Entry::first()->dedupe_key);
    }

    public function test_removes_missing_lines_softly(): void
    {
        $this->sync(self::A."\n".self::B);
        $summary = $this->sync(self::A);

        $this->assertSame(1, $summary->removed);
        $this->assertSame(1, $summary->unchanged);
        $this->assertSame(1, Entry::count());
        $this->assertSame(1, Entry::onlyTrashed()->count());
    }

    public function test_restores_trashed_match(): void
    {
        $this->sync(self::A."\n".self::B);
        $this->sync(self::A);
        $summary = $this->sync(self::A."\n".self::B);

        $this->assertSame(1, $summary->restored);
        $this->assertSame(0, $summary->added);
        $this->assertSame(2, Entry::withTrashed()->count());
        $this->assertSame(2, Entry::count());
    }

    public function test_updates_cert_comment_and_position(): void
    {
        $this->sync(self::A."\n".self::B);
        $summary = $this->sync(self::B."\n".'google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0 # main');

        $this->assertSame(2, $summary->unchanged);
        $a = Entry::where('domain', 'google.com')->first();
        $this->assertSame(1, $a->position);
        $this->assertSame('main', $a->comment);
        $this->assertSame(2, Entry::withTrashed()->count());
    }

    public function test_comments_are_kept_in_order(): void
    {
        $this->sync("# h\n".self::A."\n# h2\n".self::B);

        $this->assertSame(
            ['comment', 'record', 'comment', 'record'],
            Entry::orderBy('position')->pluck('type')->all()
        );
    }

    public function test_comments_are_reused_and_removed(): void
    {
        $this->sync("# h\n".self::A."\n# old");
        $this->sync("# h\n".self::A);

        $this->assertSame(1, Entry::where('type', 'comment')->count());
        $this->assertSame(1, Entry::onlyTrashed()->where('type', 'comment')->count());
    }

    public function test_variables_sync(): void
    {
        $this->sync("CONTACT=a@b.com\n".self::A);
        $summary = $this->sync("contact=A@b.com\n".self::A);

        $this->assertSame(2, $summary->unchanged);
        $this->assertSame('A@b.com', Entry::where('type', 'variable')->value('variable_value'));
    }

    public function test_entry_round_trips_to_line(): void
    {
        $text = "# h\n".self::A." # x\nCONTACT=a@b.com\nx.com, 9, RESELLER;ext\n";
        $this->sync($text);

        $lines = Entry::orderBy('position')->get()->map->toLine();

        $this->assertSame($text, (new Renderer())->render($lines));
    }
}
