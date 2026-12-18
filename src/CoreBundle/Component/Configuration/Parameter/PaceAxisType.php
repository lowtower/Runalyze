<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

class PaceAxisType extends Select
{
    public const string LINEAR = 'LINEAR';

    public const string REVERSE = 'REVERSE';

    public const string AS_SPEED = 'AS_SPEED';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::AS_SPEED, [
            'options' => [
                self::LINEAR => $translator->trans('linear'),
                self::REVERSE => $translator->trans('reversed linear'),
                self::AS_SPEED => $translator->trans('as speed'),
            ],
        ]);
    }
}
