<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Data browser mode
 * @author Hannes Christiansen
 */
class DataBrowserMode extends Select
{
    public const string WEEK = 'week';

    public const string MONTH = 'month';

    public function __construct(TranslatorInterface $translator)
    {
        parent::__construct(self::WEEK, [
            'options' => [
                self::WEEK => $translator->trans('Week view'),
                self::MONTH => $translator->trans('Month view'),
            ],
        ]);
    }

    public function showWeek(): bool
    {
        return $this->value() == self::WEEK;
    }

    public function showMonth(): bool
    {
        return $this->value() == self::MONTH;
    }
}
