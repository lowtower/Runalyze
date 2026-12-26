<?php

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;

class WindSpeedType extends AbstractUnitBasedType
{
    private const PaceUnit MODEL_UNIT = PaceUnit::KilometerPerHour;

    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param PaceUnit|(Closure(): PaceUnit) $velocityUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.wind_speed')]
        PaceUnit|Closure $velocityUnit
    ) {
        parent::__construct($velocityUnit);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        parent::buildView($view, $form, $options);

        /** @var PaceUnit $unit */
        $unit = $form->getConfig()->getAttribute('unit');

        $view->vars['attr']['min'] = 0;
        $view->vars['attr']['data-base-unit-factor'] = self::MODEL_UNIT->fromBaseUnit($unit->toBaseUnit(1.0));
    }

    public function transform(mixed $value): ?string
    {
        if ($value !== null) {
            if ((int) $value === 0) {
                return '0';
            }

            $value = self::MODEL_UNIT->toBaseUnit((int) $value);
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

        return $value === null ? null : (int) round(self::MODEL_UNIT->fromBaseUnit($value));
    }

    public function getParent(): string
    {
        return IntegerType::class;
    }
}
