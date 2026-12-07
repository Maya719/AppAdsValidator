<?php

namespace Maya719\AppAds\Tests\Unit;

use Maya719\AppAds\Parsing\Line;
use Maya719\AppAds\Parsing\Parser;
use PHPUnit\Framework\TestCase;

class ParserTest extends TestCase
{
    private function parse(string $content)
    {
        return (new Parser())->parse($content);
    }

    public function test_parses_record_with_cert(): void
    {
        $result = $this->parse('google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0');

        $this->assertSame([], $result->errors);
        $this->assertCount(1, $result->lines);
        $line = $result->lines[0];
        $this->assertSame(Line::RECORD, $line->type);
        $this->assertSame('google.com', $line->domain);
        $this->assertSame('pub-1234567890123456', $line->publisherId);
        $this->assertSame('DIRECT', $line->relationship);
        $this->assertSame('f08c47fec0942fa0', $line->certAuthorityId);
        $this->assertSame(1, $line->lineNumber);
    }

    public function test_parses_variable(): void
    {
        $result = $this->parse('contact=ads@example.com');

        $this->assertSame([], $result->errors);
        $this->assertSame(Line::VARIABLE, $result->lines[0]->type);
        $this->assertSame('CONTACT', $result->lines[0]->variableName);
        $this->assertSame('ads@example.com', $result->lines[0]->variableValue);
    }

    public function test_parses_standalone_comment(): void
    {
        $result = $this->parse('# AdMob');

        $this->assertSame(Line::COMMENT, $result->lines[0]->type);
        $this->assertSame('AdMob', $result->lines[0]->comment);
        $this->assertNull($result->lines[0]->dedupeKey());
    }

    public function test_inline_comment_with_commas(): void
    {
        $result = $this->parse('google.com, pub-1, DIRECT # note, more');

        $this->assertSame([], $result->errors);
        $this->assertCount(1, $result->lines);
        $this->assertNull($result->lines[0]->certAuthorityId);
        $this->assertSame('note, more', $result->lines[0]->comment);
    }

    public function test_extension_kept(): void
    {
        $result = $this->parse('google.com, pub-1, DIRECT, abc;ext=1');

        $this->assertSame([], $result->errors);
        $this->assertSame('abc', $result->lines[0]->certAuthorityId);
        $this->assertSame('ext=1', $result->lines[0]->extension);
    }

    public function test_crlf_and_bom_are_handled(): void
    {
        $result = $this->parse("\xEF\xBB\xBFgoogle.com, pub-1, DIRECT\r\n\r\nfoo.com, 2, RESELLER\r\n");

        $this->assertSame([], $result->errors);
        $this->assertCount(2, $result->lines);
        $this->assertSame('google.com', $result->lines[0]->domain);
        $this->assertSame(3, $result->lines[1]->lineNumber);
    }

    public function test_normalizes_case_and_whitespace(): void
    {
        $result = $this->parse(' Google.COM ,pub-1 , direct');

        $this->assertSame([], $result->errors);
        $line = $result->lines[0];
        $this->assertSame('google.com', $line->domain);
        $this->assertSame('pub-1', $line->publisherId);
        $this->assertSame('DIRECT', $line->relationship);
        $this->assertSame('google.com|pub-1|DIRECT', $line->dedupeKey());
    }

    public function test_variable_dedupe_key(): void
    {
        $result = $this->parse('CONTACT=Ads@Example.com');

        $this->assertSame('CONTACT|ads@example.com', $result->lines[0]->dedupeKey());
    }

    public function test_bad_relationship_is_format_error(): void
    {
        $result = $this->parse('google.com, pub-1, OWNER');

        $this->assertCount(0, $result->lines);
        $this->assertCount(1, $result->errors);
        $this->assertSame('format', $result->errors[0]->code);
        $this->assertSame(1, $result->errors[0]->line);
        $this->assertSame('google.com, pub-1, OWNER', $result->errors[0]->text);
    }

    public function test_wrong_field_count(): void
    {
        $result = $this->parse('google.com, pub-1');

        $this->assertCount(0, $result->lines);
        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_bad_domain(): void
    {
        $result = $this->parse('not a domain, 1, DIRECT');

        $this->assertCount(0, $result->lines);
        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_publisher_id_with_whitespace_is_error(): void
    {
        $result = $this->parse('google.com, pub 1, DIRECT');

        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_unknown_variable(): void
    {
        $result = $this->parse('FOO=bar');

        $this->assertCount(0, $result->lines);
        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_empty_variable_value_is_error(): void
    {
        $result = $this->parse('CONTACT=');

        $this->assertSame('format', $result->errors[0]->code);
    }

    public function test_issue_to_array(): void
    {
        $result = $this->parse('google.com, pub-1, OWNER');

        $this->assertSame(
            ['line', 'text', 'message', 'code'],
            array_keys($result->errors[0]->toArray())
        );
    }
}
