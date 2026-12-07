<?php

namespace Maya719\AppAds\Exceptions;

use RuntimeException;

class EmptyFileRefused extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Refusing to save an empty file. Send allow_empty=true to clear it.');
    }
}
