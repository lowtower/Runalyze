<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Metrics\Temperature\Unit\AbstractTemperatureUnit;
use Runalyze\Metrics\Temperature\Unit\Fahrenheit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

class TemperatureType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param AbstractTemperatureUnit|(Closure(): AbstractTemperatureUnit) $temperatureUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.temperature')]
        AbstractTemperatureUnit|Closure $temperatureUnit,
        int $modelPrecision = 0
    ) {
        $this->ModelPrecision = $modelPrecision;

        parent::__construct($temperatureUnit);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        $view->vars['attr']['data-is-fahrenheit'] = $form->getConfig()->getAttribute('unit') instanceof Fahrenheit ? '1' : '0';
    }
}
