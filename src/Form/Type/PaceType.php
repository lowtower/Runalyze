<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Component\Activity\Value\Duration;
use App\Component\Unit\PaceUnit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Pace in the unit of a sport, the model contains seconds per kilometer.
 *
 * @extends AbstractType<float|int|null>
 */
class PaceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $unit = $options['unit'];

        $builder->addModelTransformer(new CallbackTransformer(
            static fn (float|int|null $pace): string => $pace === null ? '' : self::format($unit, $pace),
            static fn (?string $value): ?float => $value === null ? null : self::parse($unit, $value)
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['input_unit'] = $options['unit']->getAppendix();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('unit')
            ->setAllowedTypes('unit', PaceUnit::class);
    }

    public function getParent(): string
    {
        return TextType::class;
    }

    private static function format(PaceUnit $unit, float|int $secondsPerKilometer): string
    {
        $value = $unit->fromBaseUnit($secondsPerKilometer);

        return $unit->isTimeFormat() ? Duration::format(round($value)) : (string) round($value, 2);
    }

    /**
     * @throws TransformationFailedException if the value does not fit to the unit
     */
    private static function parse(PaceUnit $unit, string $value): float
    {
        $value = str_replace(',', '.', trim($value));

        if ($unit->isTimeFormat()) {
            $number = preg_match('/^(\d{1,2})(?::([0-5]\d))?$/D', $value, $matches) === 1 ? 60 * (int) $matches[1] + (int) ($matches[2] ?? 0) : 0;
        } else {
            $number = preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $value) === 1 ? (float) $value : 0;
        }

        if ($number <= 0) {
            throw new TransformationFailedException('Pace is invalid');
        }

        return round($unit->toBaseUnit($number), 3);
    }
}
