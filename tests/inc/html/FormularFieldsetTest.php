<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\DomCrawler\Crawler;

#[Group('default')]
final class FormularFieldsetTest extends TestCase
{
    public function testCollapsedExclusiveFieldsetRendersDeclarativeButton(): void
    {
        $fieldset = new FormularFieldset('<strong>Options</strong>');
        $fieldset->setId('options "id"');
        $fieldset->setCollapsed();
        $fieldset->allowOnlyOneOpenedFieldset();

        ob_start();
        try {
            $fieldset->display();
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $page = new Crawler($html);
        $this->assertCount(1, $page->filter('fieldset.collapsed'));
        $legend = $page->filter('legend[data-runalyze-fieldset-toggle][data-runalyze-fieldset-exclusive]');
        $this->assertCount(1, $legend);
        $this->assertNull($legend->attr('onclick'));
        $this->assertSame('', $legend->attr('data-runalyze-fieldset-toggle'));
        $button = $legend->filter('button[type="button"][aria-expanded="false"]');
        $this->assertCount(1, $button);
        $this->assertSame('options "id"', $button->attr('aria-controls'));
        $this->assertSame('Options', $button->filter('strong')->text());
    }

    public function testUntitledFieldsetHasNoToggleWithoutRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $fieldset = new FormularFieldset();

            ob_start();
            try {
                $fieldset->display();
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }

            $page = new Crawler($html);
            $this->assertCount(1, $page->filter('fieldset.without-legend'));
            $this->assertCount(0, $page->filter('legend'));
            $this->assertFalse(TranslatorRegistry::has());
        });
    }

    public function testExpandedFieldsetRendersWithoutRegisteredTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $fieldset = new FormularFieldset('Options');

            ob_start();
            try {
                $fieldset->display();
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }

            $page = new Crawler($html);
            $this->assertCount(0, $page->filter('fieldset.collapsed'));
            $legend = $page->filter('legend[data-runalyze-fieldset-toggle=""]');
            $this->assertCount(1, $legend);
            $this->assertSame('Options', $legend->filter('button[aria-expanded="true"]')->text());
            $this->assertFalse(TranslatorRegistry::has());
        });
    }
}
