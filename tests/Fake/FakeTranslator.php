<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\Translation\IdentityTranslator;

final class FakeTranslator extends IdentityTranslator
{
    public function __construct()
    {
        $this->setLocale('en');
    }
}
