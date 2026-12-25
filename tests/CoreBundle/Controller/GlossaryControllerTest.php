<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Runalyze\Bundle\GlossaryBundle\Controller\DefaultController;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Attribute\Route;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class GlossaryControllerTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function glossaryPages(): iterable
    {
        foreach ((new ReflectionClass(DefaultController::class))->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $path = $attribute->getArguments()[0];

                yield $path => ['/glossary' . $path];
            }
        }
    }

    #[DataProvider('glossaryPages')]
    public function testGlossaryPageIsAccessibleWithoutLogin(string $url): void
    {
        self::createClient()->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    #[DataProvider('glossaryPages')]
    public function testGlossaryPageOpenedDirectlyShowsTheSiteLayout(string $url): void
    {
        self::createClient()->request('GET', $url);

        self::assertSelectorExists('html head title');
        self::assertSelectorExists('#headline a.logo');
        self::assertSelectorExists('.glossary h2');
    }

    public function testGlossaryPageInOverlayContainsOnlyTheContent(): void
    {
        $client = self::createClient();
        $client->xmlHttpRequest('GET', '/glossary/training-effect');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.glossary h2');
        self::assertSelectorNotExists('#headline');
        $this->assertStringNotContainsString('<html', (string) $client->getResponse()->getContent());
    }

    public function testTrainingEffectPageListsItsReferences(): void
    {
        $crawler = self::createClient()->request('GET', '/glossary/training-effect');

        $this->assertCount(2, $crawler->filter('.references a.external'));
    }
}
