<?php

declare(strict_types=1);

namespace App\Form\Tools;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array<string, string|null>>
 */
class BackupExportType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fileFormat', ChoiceType::class, [
                'constraints' => [new NotBlank()],
                'choices' => [
                    'Portable backup (*.json.gz)' => 'json',
                    'Database backup (*.sql.gz)' => 'sql',
                    'All activities as TCX files (*.zip)' => 'tcx',
                    'All activities as GPX files (*.zip)' => 'gpx',
                ],
            ]);
    }
}
