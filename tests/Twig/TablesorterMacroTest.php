<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

#[Group('default')]
final class TablesorterMacroTest extends TestCase
{
    public function testPagerPreservesEscapedSelectorWithoutExecutableMarkup(): void
    {
        $selector = 'table[data-name="A & B"]:first';
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), [
            'autoescape' => 'html',
            'strict_variables' => true,
        ]);
        $twig->addExtension(new TranslationExtension(new Translator('en')));

        $html = $twig->createTemplate(
            '{% import "_macro/tablesorter.html.twig" as tablesorter %}{{ tablesorter.pager(selector, false) }}'
        )->render([
            'selector' => $selector,
        ]);
        $crawler = new Crawler($html);
        $pager = $crawler->filter('#pager[data-runalyze-tablesorter-target]');

        $this->assertCount(1, $pager);
        $this->assertCount(1, $crawler->filter('#pager[hidden]'));
        $this->assertSame($selector, $pager->attr('data-runalyze-tablesorter-target'));
        $this->assertStringContainsString('data-runalyze-tablesorter-target="table[data-name=&quot;A &amp; B&quot;]:first"', $html);
        $this->assertCount(1, $pager->filter('input.pagedisplay'));
        $this->assertSame('20', $pager->filter('select.pagesize option[selected]')->attr('value'));
        $this->assertCount(0, $crawler->filter('script'));
    }
}
