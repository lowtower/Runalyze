<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Dataset\CellTemplate;
use App\Twig\HtmlExtension;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

trait RendersTemplatesTrait
{
    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data): string
    {
        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'base_logged_in.twig' => '{% block content %}{% endblock %}',
                'dashboard/page.html.twig' => '{% block page_content %}{% endblock %}',
            ]),
            new FilesystemLoader(dirname(__DIR__, 3) . '/templates'),
        ]), [
            'strict_variables' => true,
            'autoescape' => 'html',
        ]);
        $twig->addExtension(new AttributeExtension(HtmlExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            HtmlExtension::class => static fn (): HtmlExtension => new HtmlExtension(),
        ]));
        $twig->addGlobal('app', [
            'request' => [
                'xmlHttpRequest' => true,
            ],
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $label): string => $label));

        return $twig->render($template, $data);
    }

    private function renderCell(string|Markup|CellTemplate $content): string
    {
        return trim($this->renderTemplate('dataset/cell_content.html.twig', [
            'content' => $content,
        ]));
    }
}
