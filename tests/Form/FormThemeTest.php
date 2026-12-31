<?php

declare(strict_types=1);

namespace App\Tests\Form;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Twig\Environment;

#[Group('requiresKernel')]
final class FormThemeTest extends KernelTestCase
{
    public function testFieldHasNoHelpWithoutHelpText(): void
    {
        $row = $this->renderForm('{{ form_row(form) }}');

        $this->assertSame('Name', trim($row->filter('label')->text()));
        $this->assertCount(0, $row->filter('button, #name_help'));
    }

    public function testHelpTextIsShownBelowTheField(): void
    {
        $row = $this->renderForm('{{ form_row(form) }}', 'Some <help>');

        $this->assertSame('Some <help>', $row->filter('input[aria-describedby="name_help"] + #name_help')->text());
        $this->assertCount(0, $row->filter('button'));
    }

    public function testLongHelpTextOpensWithAButton(): void
    {
        $row = $this->renderForm("{{ form_row(form, {'help_tooltip': true}) }}", 'Some <help>');

        $button = $row->filter('button[type="button"][data-runalyze-tooltip]#name_help');
        $this->assertSame('Some <help>', $button->attr('title'));
        $this->assertCount(1, $button->filter('i.fa-question-circle'));
        $this->assertCount(1, $row->filter('#name_help'));
    }

    private function renderForm(string $template, ?string $help = null): Crawler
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
        ]));
    }
}
