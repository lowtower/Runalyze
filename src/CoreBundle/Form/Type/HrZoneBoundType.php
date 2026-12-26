<?php

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\HeartRateZones;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<string|null>
 * @implements DataTransformerInterface<string|null, string|null>
 */
class HrZoneBoundType extends AbstractType implements DataTransformerInterface
{
    protected bool $IsRequired = false;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $transformer = clone $this;
        $transformer->IsRequired = $options['required'] ?? $this->IsRequired;

        $builder->addModelTransformer($transformer);
    }

    public function setRequired(bool $flag = true): void
    {
        $this->IsRequired = $flag;
    }

    public function transform(mixed $zone): ?string
    {
        return $zone;
    }

    /**
     * @throws TransformationFailedException
     */
    public function reverseTransform($zone): mixed
    {
        if ($zone === null) {
            if ($this->IsRequired) {
                throw new TransformationFailedException('Zone cannot be empty');
            }

            return null;
        }

        if (! HeartRateZones::isValidBound($zone)) {
            throw new TransformationFailedException('Zone is invalid');
        }

        return $zone;
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
