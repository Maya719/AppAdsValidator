<?php

namespace Maya719\AppAds\Parsing;

/**
 * One parsed, normalized line of an app-ads.txt file.
 */
final class Line
{
    public const RECORD = 'record';

    public const VARIABLE = 'variable';

    public const COMMENT = 'comment';

    public const VARIABLES = ['CONTACT', 'SUBDOMAIN', 'OWNERDOMAIN', 'MANAGERDOMAIN', 'INVENTORYPARTNERDOMAIN'];

    public function __construct(
        public readonly string $type,
        public readonly int $lineNumber = 0,
        public readonly ?string $domain = null,
        public readonly ?string $publisherId = null,
        public readonly ?string $relationship = null,
        public readonly ?string $certAuthorityId = null,
        public readonly ?string $extension = null,
        public readonly ?string $variableName = null,
        public readonly ?string $variableValue = null,
        public readonly ?string $comment = null,
    ) {
    }

    /**
     * Key used to detect duplicates; null for comment lines (never duplicates).
     */
    public function dedupeKey(): ?string
    {
        return match ($this->type) {
            self::RECORD => strtolower($this->domain).'|'.strtolower($this->publisherId).'|'.$this->relationship,
            self::VARIABLE => $this->variableName.'|'.strtolower($this->variableValue),
            default => null,
        };
    }
}
