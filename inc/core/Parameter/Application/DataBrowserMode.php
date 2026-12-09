<?php

declare(strict_types=1);

/**
 * This file contains class::DataBrowserMode
 * @package Runalyze\Parameter\Application
 */

namespace Runalyze\Parameter\Application;

use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Data browser mode
 * @author Hannes Christiansen
 * @package Runalyze\Parameter\Application
 */
class DataBrowserMode extends \Runalyze\Parameter\Select
{
    /**
     * Month
     */
    public const string WEEK = 'week';

    /**
     * Week
     */
    public const string MONTH = 'month';

    private readonly TranslatorInterface $translator;

    /**
     * Construct
     */
    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct(self::WEEK, [
            'options' => [
                self::WEEK => $this->translator->trans('Week view'),
                self::MONTH => $this->translator->trans('Month view'),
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
