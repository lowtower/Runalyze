<?php

declare(strict_types=1);

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class PaceAxisType extends \Runalyze\Parameter\Select
{
    public const string LINEAR = 'LINEAR';

    public const string REVERSE = 'REVERSE';

    public const string AS_SPEED = 'AS_SPEED';

    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::AS_SPEED, [
            'options' => [
                self::LINEAR => $this->translator->trans('linear'),
                self::REVERSE => $this->translator->trans('reversed linear'),
                self::AS_SPEED => $this->translator->trans('as speed'),
            ],
        ]);
    }
}
