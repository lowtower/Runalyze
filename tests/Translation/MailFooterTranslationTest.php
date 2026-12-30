<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

#[Group('requiresKernel')]
final class MailFooterTranslationTest extends KernelTestCase
{
    public function testMailIsCompletelyTranslatedAndKeepsItsLinks(): void
    {
        $container = self::getContainer();
        $container->get(LocaleSwitcher::class)->setLocale('de');

        $mail = new Crawler($container->get(Environment::class)->render('mail/tools/backupGenerated.html.twig', [
            'username' => 'runner',
        ]));

        $this->assertSame('RUNALYZE · Dokumentation', $mail->filter('.footer')->text());
        $this->assertSame(
            ['https://github.com/lowtower/Runalyze', 'https://github.com/lowtower/Runalyze/wiki/Home'],
            $mail->filter('.footer a')->extract(['href'])
        );
        $this->assertSame($mail->filter('title')->text(), $mail->filter('meta[itemprop="name"]')->attr('content'));
    }
}
