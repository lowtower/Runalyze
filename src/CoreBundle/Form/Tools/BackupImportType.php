<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Tools;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array<string, bool>>
 */
class BackupImportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('overwrite_config', CheckboxType::class, [
                'required' => false,
                'label' => 'Overwrite general configuration',
            ])
            ->add('overwrite_dataset', CheckboxType::class, [
                'required' => false,
                'label' => 'Overwrite dataset configuration',
            ])
            ->add('overwrite_plugin', CheckboxType::class, [
                'required' => false,
                'label' => 'Overwrite plugins',
            ])
            ->add('delete_trainings', CheckboxType::class, [
                'required' => false,
                'label' => 'Delete all old activities',
            ])
            ->add('delete_user_data', CheckboxType::class, [
                'required' => false,
                'label' => 'Delete all old body values',
            ]);
    }
}
