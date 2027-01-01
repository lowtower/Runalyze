<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('requiresKernel')]
final class GermanTranslationCompletenessTest extends KernelTestCase
{
    #[TestWith(['messages'])]
    #[TestWith(['validators'])]
    public function testEveryExtractedMessageHasAGermanTranslation(string $domain): void
    {
        $command = new CommandTester(new Application(self::bootKernel())->find('debug:translation'));

        $command->execute([
            'locale' => 'de',
            '--domain' => $domain,
            '--only-missing' => true,
        ]);

        preg_match_all('/^\s+missing\s+.*$/m', $command->getDisplay(), $missingMessages);
        $this->assertSame([], $missingMessages[0]);
    }

    #[TestWith(['Fatigue', 'messages', 'Müdigkeit'])]
    #[TestWith(['Rest days', 'messages', 'Ruhetage'])]
    #[TestWith(['This username is already in use', 'validators', 'Dieser Nutzername wird bereits verwendet.'])]
    #[TestWith(['Running Effectiveness', 'messages', 'Laufeffektivität'])]
    #[TestWith(['Terrain Tiles', 'messages', 'Geländedaten (Terrain Tiles)'])]
    #[TestWith(['Licensing', 'messages', 'Lizenzierung'])]
    #[TestWith(['Plain text', 'messages', 'Klartext'])]
    #[TestWith(['Privacy policy', 'messages', 'Datenschutzerklärung'])]
    #[TestWith(['Loading', 'messages', 'Wird geladen'])]
    #[TestWith(['The terms of use have changed. Reload the page to review them.', 'validators', 'Die Nutzungsbedingungen wurden geändert. Lade die Seite neu, um sie zu prüfen.'])]
    #[TestWith(['Some activity form features could not be loaded. Save your changes before reloading the page.', 'messages', 'Einige Funktionen des Aktivitätsformulars konnten nicht geladen werden. Speichere deine Änderungen, bevor du die Seite neu lädst.'])]
    public function testMessageIsTranslatedIntoGerman(string $message, string $domain, string $expected): void
    {
        $translator = self::getContainer()->get('translator');

        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $this->assertSame($expected, $translator->trans($message, [], $domain, 'de'));
    }
}
