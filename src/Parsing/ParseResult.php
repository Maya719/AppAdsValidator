<?php

namespace Maya719\AppAds\Parsing;

final class ParseResult
{
    /**
     * @param  Line[]  $lines  lines that parsed cleanly, in file order
     * @param  Issue[]  $errors  format errors
     * @param  array<int, string>  $texts  original (trimmed) text keyed by line number
     */
    public function __construct(
        public readonly array $lines,
        public readonly array $errors,
        public readonly array $texts = [],
    ) {
    }
}
