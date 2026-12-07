<?php

namespace Maya719\AppAds\Tests\Unit;

use Maya719\AppAds\Parsing\Parser;
use Maya719\AppAds\Rendering\Renderer;
use PHPUnit\Framework\TestCase;

class RendererTest extends TestCase
{
    public function test_round_trip(): void
    {
        $text = "# AdMob\n"
            ."google.com, pub-1, DIRECT, f08c47fec0942fa0 # main\n"
            ."CONTACT=a@b.com\n"
            ."x.com, 9, RESELLER;ext\n";

        $lines = (new Parser())->parse($text)->lines;

        $this->assertSame($text, (new Renderer())->render($lines));
    }

    public function test_normalizes_messy_input(): void
    {
        $lines = (new Parser())->parse(" Google.COM ,pub-1 , direct ,  #  hi \r\ncontact = a@b.com")->lines;

        $this->assertSame(
            "google.com, pub-1, DIRECT # hi\nCONTACT=a@b.com\n",
            (new Renderer())->render($lines)
        );
    }

    public function test_empty_renders_empty_string(): void
    {
        $this->assertSame('', (new Renderer())->render([]));
    }
}
