<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

final readonly class PrognoseCalculatorResultTableRenderer
{
    public function __construct(
        private Environment $twig,
        private TranslatorInterface $translator
    ) {}

    /**
     * @param array<array-key, array<string, mixed>> $prognoses
     */
    public function render(array $prognoses, bool $isValid): string
    {
        return $this->twig->render('@Prognose/calculator_result_table.html.twig', [
            'prognoses' => $prognoses,
            'is_valid' => $isValid,
            'headings' => [
                'distance' => $this->translator->trans('Distance'),
                'prognosis' => $this->translator->trans('Prognosis'),
                'pace' => $this->translator->trans('Pace'),
                'difference' => $this->translator->trans('Difference'),
                'personal_best' => $this->translator->trans('Personal best'),
                'date' => $this->translator->trans('Date'),
                'invalid_input' => $this->translator->trans('Your input is invalid'),
            ],
        ]);
    }
}
