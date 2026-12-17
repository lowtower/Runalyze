<?php

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

class WindSpeedType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    protected KilometerPerHour $ModelUnit;

    /**
     * @param AbstractPaceInDecimalFormatUnit|(Closure(): AbstractPaceInDecimalFormatUnit) $velocityUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.wind_speed')]
        AbstractPaceInDecimalFormatUnit|Closure $velocityUnit
    ) {
        $this->ModelUnit = new KilometerPerHour();

        parent::__construct($velocityUnit);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        /** @var AbstractPaceInDecimalFormatUnit&KilometerPerHour $modelUnit */
        $modelUnit = $this->ModelUnit;
        /** @var AbstractPaceInDecimalFormatUnit $unit */
        $unit = $form->getConfig()->getAttribute('unit');

        $view->vars['attr']['min'] = 0;
        $view->vars['attr']['data-base-unit-factor'] = $modelUnit->getDividendFromBaseUnit() / $unit->getDividendFromBaseUnit();
    }

    public function transform(mixed $value): ?string
    {
        if ($value !== null) {
            if ((int) $value === 0) {
                return '0';
            }

            $value = $this->ModelUnit->toBaseUnit((int) $value);
        }

        return $value === null ? null : (string) round($this->getUnit()->fromBaseUnit($value));
    }

    public function reverseTransform(mixed $value): ?int
    {
        if ($value !== null) {
            if ((int) $value === 0) {
                return 0;
            }

            $value = $this->getUnit()->toBaseUnit((int) $value);
        }

        return $value === null ? null : (int) round($this->ModelUnit->fromBaseUnit($value));
    }

    public function getParent(): string
    {
        return IntegerType::class;
    }
}
