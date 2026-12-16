<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Tests\Fake\FakeTranslator;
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

    public function testConfigurationDependentCollapseUsesExplicitTranslator(): void
    {
        new LegacyStateFixture()->run(function (): void {
            $fieldset = new FormularFieldset('GPS', new FakeTranslator());
            $fieldset->setConfValueToSaveStatus('GPS');

            ob_start();
            try {
                $fieldset->display();
                $html = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }

            $page = new Crawler($html);
            $this->assertCount(1, $page->filter('fieldset.collapsed'));
            $this->assertCount(1, $page->filter('legend[data-runalyze-fieldset-toggle="GPS"] button[aria-expanded="false"]'));
            $this->assertFalse(TranslatorRegistry::has());
        });
    }
}
