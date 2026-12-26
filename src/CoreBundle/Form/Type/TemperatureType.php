<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

class TemperatureType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param TemperatureUnit|(Closure(): TemperatureUnit) $temperatureUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.temperature')]
        TemperatureUnit|Closure $temperatureUnit,
        int $modelPrecision = 0
    ) {
        $this->ModelPrecision = $modelPrecision;

        parent::__construct($temperatureUnit);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        $view->vars['attr']['data-is-fahrenheit'] = $form->getConfig()->getAttribute('unit') === TemperatureUnit::Fahrenheit ? '1' : '0';
    }
}
