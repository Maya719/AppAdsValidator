<?php

namespace Maya719\AppAds\Validation;

use Maya719\AppAds\Parsing\Issue;
use Maya719\AppAds\Parsing\Line;
use Maya719\AppAds\Parsing\Parser;

/**
 * Validates a full app-ads.txt text: IAB format, provider rules and duplicates.
 */
final class Validator
{
    public function __construct(
        private readonly Parser $parser,
        private readonly ProviderRules $rules,
    ) {
    }

    public function validate(string $content, bool $force = false): ValidationResult
    {
        $parsed = $this->parser->parse($content);
        $errors = $parsed->errors;
        $warnings = [];
        $seen = [];

        foreach ($parsed->lines as $line) {
            $text = $parsed->texts[$line->lineNumber] ?? '';

            $key = $line->dedupeKey();
            if ($key !== null) {
                if (isset($seen[$key])) {
                    $errors[] = new Issue($line->lineNumber, $text, "Duplicate of line {$seen[$key]}", 'duplicate');
                } else {
                    $seen[$key] = $line->lineNumber;
                }
            }

            if ($line->type !== Line::RECORD) {
                continue;
            }

            foreach ($this->checkProvider($line, $text) as $issue) {
                if ($issue->code === 'provider' && ! $force) {
                    $errors[] = $issue;
                } else {
                    $warnings[] = $issue;
                }
            }
        }

        usort($errors, fn (Issue $a, Issue $b) => $a->line <=> $b->line);

        return new ValidationResult($parsed->lines, $errors, $warnings);
    }

    /**
     * @return Issue[]
     */
    private function checkProvider(Line $line, string $text): array
    {
        $rule = $this->rules->for($line->domain);

        if ($rule === null) {
            return [new Issue(
                $line->lineNumber,
                $text,
                "{$line->domain} is not in the provider list, double-check spelling",
                'unknown_provider',
            )];
        }

        $name = $rule['name'] ?? $line->domain;
        $docs = isset($rule['docs']) ? " (see {$rule['docs']})" : '';
        $issues = [];

        if (isset($rule['publisher_id']) && ! preg_match($rule['publisher_id'], $line->publisherId)) {
            $issues[] = new Issue($line->lineNumber, $text, "Publisher ID does not match {$name} format{$docs}", 'provider');
        }

        if (isset($rule['cert_authority_id'])) {
            if ($line->certAuthorityId === null) {
                $issues[] = new Issue(
                    $line->lineNumber,
                    $text,
                    "{$name} lines should end with certification authority ID {$rule['cert_authority_id']}{$docs}",
                    'missing_cert',
                );
            } elseif (strcasecmp($line->certAuthorityId, $rule['cert_authority_id']) !== 0) {
                $issues[] = new Issue(
                    $line->lineNumber,
                    $text,
                    "Certification authority ID for {$name} should be {$rule['cert_authority_id']}{$docs}",
                    'provider',
                );
            }
        }

        return $issues;
    }
}
