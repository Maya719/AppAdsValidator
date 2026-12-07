<?php

namespace Maya719\AppAds\Parsing;

/**
 * A single error or warning tied to a line of the submitted file.
 *
 * Codes: format, provider (errors); duplicate, missing_cert, possible_typo (warnings).
 */
final class Issue
{
    public function __construct(
        public readonly int $line,
        public readonly string $text,
        public readonly string $message,
        public readonly string $code,
    ) {
    }

    /**
     * @return array{line: int, text: string, message: string, code: string}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'text' => $this->text,
            'message' => $this->message,
            'code' => $this->code,
        ];
    }
}
