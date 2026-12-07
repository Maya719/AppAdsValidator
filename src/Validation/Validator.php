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

        $lines = $this->mergeDuplicates($parsed->lines, $parsed->texts, $warnings);

        foreach ($lines as $line) {
            $text = $parsed->texts[$line->lineNumber] ?? '';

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
        usort($warnings, fn (Issue $a, Issue $b) => $a->line <=> $b->line);

        return new ValidationResult($lines, $errors, $warnings);
    }

    /**
     * Repeated sellers (same domain, publisher ID and relationship) are merged into
     * the first occurrence instead of blocking the save: real files often repeat
     * lines when several networks' lists are pasted together. A certification
     * authority ID found only on a later copy is kept; conflicting IDs keep the
     * first one. Every merge is reported as a "duplicate" warning.
     *
     * @param  Line[]  $lines
     * @param  array<int, string>  $texts
     * @param  Issue[]  $warnings
     * @return Line[]
     */
    private function mergeDuplicates(array $lines, array $texts, array &$warnings): array
    {
        $kept = [];
        $indexByKey = [];

        foreach ($lines as $line) {
            $key = $line->dedupeKey();

            if ($key === null || ! isset($indexByKey[$key])) {
                if ($key !== null) {
                    $indexByKey[$key] = count($kept);
                }
                $kept[] = $line;

                continue;
            }

            $index = $indexByKey[$key];
            $first = $kept[$index];
            $text = $texts[$line->lineNumber] ?? '';
            $message = "Duplicate of line {$first->lineNumber}, removed";

            if ($line->certAuthorityId !== null) {
                if ($first->certAuthorityId === null) {
                    $kept[$index] = $this->withCert($first, $line->certAuthorityId);
                    $message = "Duplicate of line {$first->lineNumber}, merged (kept its certification authority ID {$line->certAuthorityId})";
                } elseif (strcasecmp($first->certAuthorityId, $line->certAuthorityId) !== 0) {
                    $message = "Duplicate of line {$first->lineNumber} with a different certification authority ID "
                        ."({$line->certAuthorityId} here, {$first->certAuthorityId} on line {$first->lineNumber}); "
                        ."kept line {$first->lineNumber}, check which one is correct";
                }
            }

            $warnings[] = new Issue($line->lineNumber, $text, $message, 'duplicate');
        }

        return $kept;
    }

    /**
     * A known network domain one or two letters away from an unknown one, e.g.
     * goggle.com → google.com. Unknown domains that resemble nothing are fine:
     * real files list hundreds of reseller exchanges.
     */
    private function lookalike(string $domain): ?string
    {
        foreach (array_keys($this->rules->all()) as $known) {
            $distance = levenshtein($domain, $known);
            if ($distance > 0 && $distance <= 2) {
                return $known;
            }
        }

        return null;
    }

    private function withCert(Line $line, string $cert): Line
    {
        return new Line(
            $line->type,
            $line->lineNumber,
            domain: $line->domain,
            publisherId: $line->publisherId,
            relationship: $line->relationship,
            certAuthorityId: $cert,
            extension: $line->extension,
            variableName: $line->variableName,
            variableValue: $line->variableValue,
            comment: $line->comment,
        );
    }

    /**
     * @return Issue[]
     */
    private function checkProvider(Line $line, string $text): array
    {
        $rule = $this->rules->for($line->domain);

        if ($rule === null) {
            $lookalike = $this->lookalike($line->domain);

            return $lookalike === null ? [] : [new Issue(
                $line->lineNumber,
                $text,
                "{$line->domain} looks like {$lookalike} (".($this->rules->for($lookalike)['name'] ?? $lookalike).'), check the spelling',
                'possible_typo',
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
