<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;

/**
 * @template TData
 * @extends AbstractType<TData>
 */
abstract class AbstractTokenStorageAwareType extends AbstractType
{
    use TokenStorageAwareTypeTrait;
}
