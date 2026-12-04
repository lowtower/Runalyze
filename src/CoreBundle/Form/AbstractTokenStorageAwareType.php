<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form;

use Symfony\Component\Form\AbstractType;

/**
 * @template TData
 * @extends AbstractType<TData>
 */
abstract class AbstractTokenStorageAwareType extends AbstractType
{
    use TokenStorageAwareTypeTrait;
}
