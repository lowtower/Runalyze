<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use Twig\Environment;

/**
 * For templates that use Twig components, belongs into a KernelTestCase
 */
trait RendersApplicationTemplatesTrait
{
    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data): string
    {
        return self::getContainer()->get(Environment::class)->render($template, $data);
    }
}
