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

    public function test_force_does_not_bypass_duplicates(): void
    {
        $result = $this->validate(self::GOOD."\n".self::GOOD, force: true);

        $this->assertSame(['duplicate'], $this->codes($result->errors));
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
        $result = $this->validate('newnetwork.io, 77, DIRECT');

        $this->assertTrue($result->isValid());
        $this->assertSame(['unknown_provider'], $this->codes($result->warnings));
        $this->assertStringContainsString('newnetwork.io', $result->warnings[0]->message);
    }

    public function test_duplicates_ignore_case_and_spacing(): void
    {
        $result = $this->validate(self::GOOD."\nGOOGLE.com ,pub-1234567890123456, direct, f08c47fec0942fa0");

        $this->assertSame(['duplicate'], $this->codes($result->errors));
        $this->assertSame(2, $result->errors[0]->line);
        $this->assertSame('Duplicate of line 1', $result->errors[0]->message);
    }

    public function test_same_id_different_relationship_is_not_duplicate(): void
    {
        $result = $this->validate(self::GOOD."\ngoogle.com, pub-1234567890123456, RESELLER, f08c47fec0942fa0");

        $this->assertTrue($result->isValid());
    }

    public function test_duplicate_variables(): void
    {
        $result = $this->validate("CONTACT=a@b.com\ncontact=A@B.com");

        $this->assertSame(['duplicate'], $this->codes($result->errors));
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
        $array = $this->validate("bad\nnewnetwork.io, 77, DIRECT")->toArray();

        $this->assertFalse($array['valid']);
        $this->assertSame(1, $array['errors'][0]['line']);
        $this->assertSame('unknown_provider', $array['warnings'][0]['code']);
    }

    public function test_errors_are_sorted_by_line(): void
    {
        $result = $this->validate(self::GOOD."\n".self::GOOD."\nbad line");

        $this->assertSame([2, 3], array_map(fn ($i) => $i->line, $result->errors));
    }
}
