<?php

declare(strict_types=1);

namespace App\Component\Legal;

enum LegalDocument: string
{
    case Terms = 'terms';
    case Privacy = 'privacy';
}
