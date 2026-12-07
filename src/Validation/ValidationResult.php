<?php

namespace Maya719\AppAds\Validation;

use Maya719\AppAds\Parsing\Issue;
use Maya719\AppAds\Parsing\Line;

final class ValidationResult
{
    /**
     * @param  Line[]  $lines  every line that parsed; only meaningful when isValid()
     * @param  Issue[]  $errors
     * @param  Issue[]  $warnings
     */
    public function __construct(
        public readonly array $lines,
        public readonly array $errors,
        public readonly array $warnings,
    ) {
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /**
     * Record and variable lines (comments excluded).
     */
    public function entriesCount(): int
    {
        return count(array_filter($this->lines, fn (Line $l) => $l->type !== Line::COMMENT));
    }

    /**
     * Seller record lines only (no variables, no comments).
     */
    public function recordsCount(): int
    {
        return count(array_filter($this->lines, fn (Line $l) => $l->type === Line::RECORD));
    }

    /**
     * @return array{valid: bool, errors: array<int, array>, warnings: array<int, array>}
     */
    public function toArray(): array
    {
        return [
            'valid' => $this->isValid(),
            'errors' => array_map(fn (Issue $i) => $i->toArray(), $this->errors),
            'warnings' => array_map(fn (Issue $i) => $i->toArray(), $this->warnings),
        ];
    }
}
