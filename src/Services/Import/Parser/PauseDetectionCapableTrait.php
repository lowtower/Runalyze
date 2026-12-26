<?php

namespace App\Services\Import\Parser;

trait PauseDetectionCapableTrait
{
    protected bool $DetectPauses = true;

    public function activatePauseDetection(bool $flag = true): void
    {
        $this->DetectPauses = $flag;
    }
}
