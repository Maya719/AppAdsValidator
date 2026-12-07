<?php

namespace Maya719\AppAds\Exceptions;

use Maya719\AppAds\Validation\ValidationResult;
use RuntimeException;

class ValidationFailed extends RuntimeException
{
    public function __construct(public readonly ValidationResult $result)
    {
        parent::__construct('The file has errors.');
    }
}
