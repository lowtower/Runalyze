<?php

declare(strict_types=1);

namespace Runalyze\Profile\View;

use Runalyze\Common\Enum\AbstractEnum;

class DatasetPrivacyProfile extends AbstractEnum
{
    public const int PRIVATE_KEY = 0;

    public const int PUBLIC_KEY = 1;
}
