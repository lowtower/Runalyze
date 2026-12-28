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

        $this->assertSame('Folge Runalyze auf Twitter, Facebook oder Instagram.', $mail->filter('.footer')->text());
        $this->assertSame(
            ['https://twitter.com/runalyzede', 'https://www.facebook.com/Runalyze', 'https://www.instagram.com/Runalyze'],
            $mail->filter('.footer a')->extract(['href'])
        );
        $this->assertSame($mail->filter('title')->text(), $mail->filter('meta[itemprop="name"]')->attr('content'));
    }
}
