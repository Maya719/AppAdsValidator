<?php

namespace Maya719\AppAds\Exceptions;

use RuntimeException;

class SaveInProgress extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another save is in progress. Try again.');
    }
}
