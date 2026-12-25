<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Twig;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Twig\HtmlExtension;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Extension\AttributeExtension;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFilter;

#[Group('default')]
final class BoxedValueMacroTest extends TestCase
{
    private function renderLabel(string|Markup $label): Crawler
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3) . '/templates'), [
            'autoescape' => 'html',
        ]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $message): string => $message));
        $twig->addExtension(new AttributeExtension(HtmlExtension::class));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            HtmlExtension::class => static fn (): HtmlExtension => new HtmlExtension(),
        ]));

        return new Crawler($twig->createTemplate(
            '{% from "_macro/utilities.html.twig" import boxedValue %}{{ boxedValue("5", "km", label, "50%") }}'
        )->render([
            'label' => $label,
        ]))->filter('.boxed-value-info');
    }

    public function testUserTextIsEscapedAndKeptOnOneLine(): void
    {
        $label = $this->renderLabel('Trail <img src="run">');

        $this->assertCount(0, $label->filter('img'));
        $this->assertSame("Trail\u{A0}<img\u{A0}src=\"run\">", $label->text(normalizeWhitespace: false));
    }

    public function testMarkupIsKept(): void
    {
        $label = $this->renderLabel(new Markup('VO<sub>2</sub>max', 'UTF-8'));

        $this->assertSame('VO<sub>2</sub>max', $label->html());
    }
}
