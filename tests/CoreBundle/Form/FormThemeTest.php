<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

#[Group('requiresKernel')]
final class FormThemeTest extends KernelTestCase
{
    public function testLabelHasNoHelpIconWithoutHelpText(): void
    {
        $label = $this->renderLabel('{{ form_row(form) }}');

        $this->assertSame('Name', trim($label->text()));
        $this->assertCount(0, $label->filter('i'));
    }

    #[TestWith(["{{ form_row(form, {'help': 'Some <help>'}) }}"])]
    #[TestWith(["{{ form_label(form, null, {'help': 'Some <help>'}) }}"])]
    public function testLabelShowsTheHelpText(string $template): void
    {
        $icon = $this->renderLabel($template)->filter('span[rel="tooltip"]');

        $this->assertSame('Some <help>', $icon->attr('data-original-title'));
        $this->assertCount(1, $icon->filter('i.fa-question-circle'));
    }

    public function testHelpOptionOfTheFieldIsShown(): void
    {
        $label = $this->renderLabel('{{ form_row(form) }}', 'From the form type');

        $this->assertSame('From the form type', $label->filter('span[rel="tooltip"]')->attr('data-original-title'));
    }

    private function renderLabel(string $template, ?string $help = null): Crawler
    {
        $formFactory = self::getContainer()->get('form.factory');
        $this->assertInstanceOf(FormFactoryInterface::class, $formFactory);
        $twig = self::getContainer()->get(\Twig\Environment::class);
        $this->assertInstanceOf(Environment::class, $twig);

        $form = $formFactory->createNamed('name', TextType::class, null, [
            'help' => $help,
        ]);

        return new Crawler($twig->createTemplate($template)->render([
            'form' => $form->createView(),
        ]))->filter('label');
    }
}
