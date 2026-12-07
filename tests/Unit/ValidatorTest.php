<?php

namespace Maya719\AppAds\Tests\Unit;

use Maya719\AppAds\Parsing\Parser;
use Maya719\AppAds\Validation\ProviderRules;
use Maya719\AppAds\Validation\ValidationResult;
use Maya719\AppAds\Validation\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    private const GOOD = 'google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0';

    private function validate(string $content, bool $force = false): ValidationResult
    {
        return (new Validator(new Parser(), new ProviderRules()))->validate($content, $force);
    }

    private function codes(array $issues): array
    {
        return array_map(fn ($i) => $i->code, $issues);
    }

    public function test_valid_google_line_has_no_issues(): void
    {
        $result = $this->validate(self::GOOD);

        $this->assertTrue($result->isValid());
        $this->assertSame([], $result->errors);
        $this->assertSame([], $result->warnings);
        $this->assertCount(1, $result->lines);
    }

    public function test_bad_google_publisher_id_is_error(): void
    {
        $result = $this->validate('google.com, 12345, DIRECT, f08c47fec0942fa0');

        $this->assertFalse($result->isValid());
        $this->assertSame(['provider'], $this->codes($result->errors));
        $this->assertStringContainsString('Google AdMob', $result->errors[0]->message);
        $this->assertStringContainsString('https://support.google.com/admob/answer/9363762', $result->errors[0]->message);
    }

    public function test_force_turns_provider_error_into_warning(): void
    {
        $result = $this->validate('google.com, 12345, DIRECT, f08c47fec0942fa0', force: true);

        $this->assertTrue($result->isValid());
        $this->assertContains('provider', $this->codes($result->warnings));
    }

    public function test_force_does_not_bypass_format_errors(): void
    {
        $result = $this->validate('google.com, pub-1, OWNER', force: true);

        $this->assertFalse($result->isValid());
        $this->assertSame(['format'], $this->codes($result->errors));
    }

    public function test_exact_duplicate_is_dropped_with_warning(): void
    {
        $result = $this->validate(self::GOOD."\n".self::GOOD);

        $this->assertTrue($result->isValid());
        $this->assertCount(1, $result->lines);
        $this->assertSame(['duplicate'], $this->codes($result->warnings));
        $this->assertSame(2, $result->warnings[0]->line);
        $this->assertSame('Duplicate of line 1, removed', $result->warnings[0]->message);
    }

    public function test_duplicate_without_cert_merges_into_line_with_cert(): void
    {
        $result = $this->validate("openx.com,540679900,RESELLER\nunity3d.com, 1, DIRECT, 96cabb5fbdde37a7\nopenx.com, 540679900, RESELLER, 6a698e2ec38604c6");

        $this->assertTrue($result->isValid());
        $this->assertCount(2, $result->lines);
        $this->assertSame('openx.com', $result->lines[0]->domain, 'merged line keeps the first position');
        $this->assertSame('6a698e2ec38604c6', $result->lines[0]->certAuthorityId);
        $this->assertSame(1, $result->lines[0]->lineNumber);
        $this->assertSame('Duplicate of line 1, merged (kept its certification authority ID 6a698e2ec38604c6)', $result->warnings[array_search('duplicate', $this->codes($result->warnings))]->message);
    }

    public function test_duplicate_missing_cert_keeps_first_cert(): void
    {
        $result = $this->validate("media.net, 8CUI89K0D, RESELLER, 818f58666cabc936\nmedia.net, 8CUI89K0D, RESELLER");

        $this->assertCount(1, $result->lines);
        $this->assertSame('818f58666cabc936', $result->lines[0]->certAuthorityId);
    }

    public function test_duplicate_with_conflicting_cert_keeps_first_and_warns(): void
    {
        $result = $this->validate("themediagrid.com, NC7LXT, RESELLER, 9fac4a4a87c2a44f\nthemediagrid.com, NC7LXT, RESELLER, 35d5010d7789b49d");

        $this->assertTrue($result->isValid());
        $this->assertCount(1, $result->lines);
        $this->assertSame('9fac4a4a87c2a44f', $result->lines[0]->certAuthorityId);
        $duplicate = $result->warnings[array_search('duplicate', $this->codes($result->warnings))];
        $this->assertStringContainsString('9fac4a4a87c2a44f', $duplicate->message);
        $this->assertStringContainsString('35d5010d7789b49d', $duplicate->message);
    }

    public function test_provider_rules_check_the_merged_line(): void
    {
        $result = $this->validate("google.com, pub-1234567890123456, DIRECT\ngoogle.com, pub-1234567890123456, DIRECT, deadbeef");

        $this->assertSame(['provider'], $this->codes($result->errors));
        $this->assertSame(1, $result->errors[0]->line);
    }

    public function test_wrong_cert_is_error(): void
    {
        $result = $this->validate('google.com, pub-1234567890123456, DIRECT, deadbeef');

        $this->assertSame(['provider'], $this->codes($result->errors));
    }

    public function test_cert_comparison_is_case_insensitive(): void
    {
        $this->assertTrue($this->validate('google.com, pub-1234567890123456, DIRECT, F08C47FEC0942FA0')->isValid());
    }

    public function test_missing_cert_is_warning(): void
    {
        $result = $this->validate('google.com, pub-1234567890123456, DIRECT');

        $this->assertTrue($result->isValid());
        $this->assertSame(['missing_cert'], $this->codes($result->warnings));
    }

    public function test_unknown_domain_is_warning(): void
    {
        // Real files list hundreds of reseller exchanges: unknown alone is not worth a warning.
        $result = $this->validate("newnetwork.io, 77, DIRECT\nrubiconproject.com, 25978, RESELLER");

        $this->assertTrue($result->isValid());
        $this->assertSame([], $result->warnings);
    }

    public function test_domain_close_to_known_network_is_possible_typo(): void
    {
        $result = $this->validate("goggle.com, pub-1234567890123456, DIRECT\naplovin.com, x, DIRECT");

        $this->assertTrue($result->isValid());
        $this->assertSame(['possible_typo', 'possible_typo'], $this->codes($result->warnings));
        $this->assertSame('goggle.com looks like google.com (Google AdMob), check the spelling', $result->warnings[0]->message);
        $this->assertStringContainsString('applovin.com', $result->warnings[1]->message);
    }

    public function test_duplicates_ignore_case_and_spacing(): void
    {
        $result = $this->validate(self::GOOD."\nGOOGLE.com ,pub-1234567890123456, direct, f08c47fec0942fa0");

        $this->assertTrue($result->isValid());
        $this->assertCount(1, $result->lines);
        $this->assertSame(['duplicate'], $this->codes($result->warnings));
        $this->assertSame(2, $result->warnings[0]->line);
    }

    public function test_same_id_different_relationship_is_not_duplicate(): void
    {
        $result = $this->validate(self::GOOD."\ngoogle.com, pub-1234567890123456, RESELLER, f08c47fec0942fa0");

        $this->assertTrue($result->isValid());
    }

    public function test_duplicate_variables(): void
    {
        $result = $this->validate("CONTACT=a@b.com\ncontact=A@B.com");

        $this->assertTrue($result->isValid());
        $this->assertCount(1, $result->lines);
        $this->assertSame(['duplicate'], $this->codes($result->warnings));
    }

    public function test_comments_never_duplicate(): void
    {
        $this->assertTrue($this->validate("# a\n# a")->isValid());
    }

    public function test_entries_count_excludes_comments(): void
    {
        $result = $this->validate("# header\n".self::GOOD."\nCONTACT=a@b.com");

        $this->assertSame(2, $result->entriesCount());
    }

    public function test_to_array_shape(): void
    {
        $array = $this->validate("bad\ngoggle.com, 77, DIRECT")->toArray();

        $this->assertFalse($array['valid']);
        $this->assertSame(1, $array['errors'][0]['line']);
        $this->assertSame('possible_typo', $array['warnings'][0]['code']);
    }

    public function test_errors_are_sorted_by_line(): void
    {
        $result = $this->validate("bad one\n".self::GOOD."\ngoogle.com, 1, DIRECT, f08c47fec0942fa0\nbad two");

        $this->assertSame([1, 3, 4], array_map(fn ($i) => $i->line, $result->errors));
    }
}
