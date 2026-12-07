<?php

namespace Maya719\AppAds\Parsing;

/**
 * Parses app-ads.txt text (IAB ads.txt 1.1 format) into normalized lines.
 */
final class Parser
{
    private const DOMAIN_PATTERN = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    public function parse(string $content): ParseResult
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $lines = [];
        $errors = [];
        $texts = [];

        foreach (preg_split('/\r\n|\n|\r/', $content) as $index => $raw) {
            $text = trim($raw);
            if ($text === '') {
                continue;
            }

            $texts[$index + 1] = $text;
            $result = $this->parseLine($text, $index + 1);

            if ($result instanceof Issue) {
                $errors[] = $result;
            } else {
                $lines[] = $result;
            }
        }

        return new ParseResult($lines, $errors, $texts);
    }

    private function parseLine(string $text, int $number): Line|Issue
    {
        if (str_starts_with($text, '#')) {
            return new Line(Line::COMMENT, $number, comment: trim(substr($text, 1)));
        }

        $comment = null;
        $body = $text;
        $hash = strpos($text, '#');
        if ($hash !== false) {
            $comment = trim(substr($text, $hash + 1));
            $comment = $comment === '' ? null : $comment;
            $body = trim(substr($text, 0, $hash));
        }

        if (preg_match('/^([A-Za-z]+)\s*=\s*(.*)$/', $body, $m) && ! str_contains($m[1], ',')) {
            return $this->parseVariable(strtoupper($m[1]), trim($m[2]), $comment, $text, $number);
        }

        return $this->parseRecord($body, $comment, $text, $number);
    }

    private function parseVariable(string $name, string $value, ?string $comment, string $text, int $number): Line|Issue
    {
        if (! in_array($name, Line::VARIABLES, true)) {
            return $this->error($number, $text, "Unknown variable {$name}. Allowed: ".implode(', ', Line::VARIABLES));
        }

        if ($value === '') {
            return $this->error($number, $text, "Variable {$name} needs a value");
        }

        return new Line(Line::VARIABLE, $number, variableName: $name, variableValue: $value, comment: $comment);
    }

    private function parseRecord(string $body, ?string $comment, string $text, int $number): Line|Issue
    {
        $extension = null;
        $semicolon = strpos($body, ';');
        if ($semicolon !== false) {
            $extension = trim(substr($body, $semicolon + 1));
            $extension = $extension === '' ? null : $extension;
            $body = substr($body, 0, $semicolon);
        }

        $fields = array_map('trim', explode(',', $body));
        $count = count($fields);

        if ($count < 3 || $count > 4) {
            return $this->error($number, $text, "Expected 3 or 4 comma-separated fields (domain, publisher ID, relationship, optional cert ID), found {$count}");
        }

        $domain = strtolower($fields[0]);
        if (! preg_match(self::DOMAIN_PATTERN, $domain)) {
            return $this->error($number, $text, "\"{$fields[0]}\" is not a valid ad system domain");
        }

        $publisherId = $fields[1];
        if ($publisherId === '' || preg_match('/\s/', $publisherId)) {
            return $this->error($number, $text, 'Publisher ID must be non-empty and contain no spaces');
        }

        $relationship = strtoupper($fields[2]);
        if (! in_array($relationship, ['DIRECT', 'RESELLER'], true)) {
            return $this->error($number, $text, 'Relationship must be DIRECT or RESELLER');
        }

        $cert = $fields[3] ?? '';

        return new Line(
            Line::RECORD,
            $number,
            domain: $domain,
            publisherId: $publisherId,
            relationship: $relationship,
            certAuthorityId: $cert === '' ? null : $cert,
            extension: $extension,
            comment: $comment,
        );
    }

    private function error(int $number, string $text, string $message): Issue
    {
        return new Issue($number, $text, $message, 'format');
    }
}
