<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class FormularTest extends TestCase
{
    public function testFormRendersHiddenValuesFieldsMessagesAndSubmitButtons(): void
    {
        $translator = new FakeTranslator();
        $form = new Formular('settings?example=1&mode=edit');
        $form->setId('example');
        $form->addCSSclass('ajax');
        $form->setHeader('Example');
        $form->addHiddenValue('token', 'a & "b"');

        $first = new FormularFieldset('First', $translator);
        $field = new FormularSelectBox('sport', 'Sport', '2');
        $field->setOptions([
            1 => 'Running',
            2 => 'Cycling',
        ]);
        $first->addField($field);
        $first->addInfo('Choose a sport');
        $first->setHtmlCodeBeforeFields('<span class="before">Before</span>');
        $first->setHtmlCode('<span class="after">After</span>');
        $form->addFieldset($first);

        $second = new FormularFieldset('Second', $translator);
        $form->addFieldset($second, false);
        $form->setLayoutForFields('w50');
        $form->allowOnlyOneOpenedFieldset();
        $form->addFailure('Invalid selection');
        $form->addSubmitButton('Save');
        $form->setSubmitButtonsCentered();

        ob_start();
        try {
            $form->display();
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $page = new Crawler($html);
        $rendered = $page->filter('form#example.ajax');

        $this->assertCount(1, $rendered);
        $this->assertSame('settings?example=1&mode=edit', $rendered->attr('action'));
        $this->assertSame('post', $rendered->attr('method'));
        $this->assertSame('Example', $rendered->filter('h1')->text());
        $this->assertSame('a & "b"', $rendered->filter('input[type="hidden"][name="token"]')->attr('value'));
        $this->assertSame(['example_legend_0', 'example_legend_1'], $rendered->filter('fieldset')->each(
            static fn (Crawler $fieldset): ?string => $fieldset->attr('id')
        ));
        $this->assertCount(2, $rendered->filter('legend[data-runalyze-fieldset-exclusive]'));
        $this->assertCount(1, $rendered->filter('fieldset#example_legend_1.collapsed'));
        $this->assertSame('2', $rendered->filter('div.w50 select[name="sport"] option[selected]')->attr('value'));
        $this->assertSame('Choose a sport', $rendered->filter('.fieldset-messages .info')->text());
        $this->assertSame('Before', $rendered->filter('.before')->text());
        $this->assertSame('After', $rendered->filter('.after')->text());
        $this->assertSame('Invalid selection', $rendered->filter('p.error')->text());
        $this->assertSame('Save', $rendered->filter('div.c input[type="submit"][name="submit"]')->attr('value'));
    }
}
