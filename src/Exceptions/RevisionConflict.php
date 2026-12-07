<?php

namespace Maya719\AppAds\Exceptions;

use RuntimeException;

class RevisionConflict extends RuntimeException
{
    public function __construct(public readonly ?int $latestRevisionId)
    {
        parent::__construct('The file was changed by someone else.');
    }
}
