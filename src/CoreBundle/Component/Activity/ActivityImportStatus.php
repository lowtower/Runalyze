<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

enum ActivityImportStatus: string
{
    case Imported = 'successfully imported';
    case Duplicate = 'is a duplicate';
    case Failed = 'could not be imported';
}
