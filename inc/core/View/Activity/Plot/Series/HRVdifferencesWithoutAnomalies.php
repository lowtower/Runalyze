<?php

declare(strict_types=1);

/**
 * This file contains class::HRVdifferencesWithoutAnomalies
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: heart rate variability
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class HRVdifferencesWithoutAnomalies extends HRVwithoutAnomalies
{
    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator
    ) {
        parent::__construct($context, $translator);

        $this->setDifferencesFromData();
    }

    protected function setDifferencesFromData()
    {
        $prev = false;

        foreach ($this->Data as $key => $value) {
            if ($prev === false) {
                unset($this->Data[$key]);
            } else {
                $this->Data[$key] = ($value - $prev);
            }

            $prev = $value;
        }
    }

    protected function initOptions()
    {
        parent::initOptions();

        $this->Label = $this->translator->trans('Difference');
    }
}
