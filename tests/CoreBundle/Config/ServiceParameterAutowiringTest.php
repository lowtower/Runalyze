<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Config;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\Availability;
use Runalyze\Bundle\CoreBundle\Component\Tool\Poster\FileHandler;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookupException;
use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Bundle\CoreBundle\Services\UnsubscribeHashGenerator;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[Group('default')]
final class ServiceParameterAutowiringTest extends TestCase
{
    public function testConfiguredLocaleDefinitionsAreAutowired(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('locales', [
            'en' => [
                'name' => 'English',
                'locale' => 'en_US',
            ],
            'de' => [
                'name' => 'Deutsch',
                'locale' => 'de_DE',
            ],
        ]);
        $container->register(SupportedLocales::class)
            ->setAutowired(true)
            ->setPublic(true);
        $container->compile(true);

        // @phpstan-ignore symfonyContainer.privateService (This isolated container explicitly registers the service as public.)
        $locales = $container->get(SupportedLocales::class);
        $this->assertInstanceOf(SupportedLocales::class, $locales);
        $this->assertSame(['en', 'de'], $locales->getCodes());
        $this->assertSame([
            'English' => 'en',
            'Deutsch' => 'de',
        ], $locales->getChoices());
    }

    public function testConfiguredApplicationSecretIsAutowired(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('app.secret', 'test-secret');
        $container->register(UnsubscribeHashGenerator::class)
            ->setAutowired(true)
            ->setPublic(true);
        $container->compile(true);

        // @phpstan-ignore symfonyContainer.privateService (This isolated container explicitly registers the service as public.)
        $generator = $container->get(UnsubscribeHashGenerator::class);
        $this->assertInstanceOf(UnsubscribeHashGenerator::class, $generator);
        $this->assertSame(hash_hmac('sha256', 'alice', 'test-secret'), $generator->generate('alice'));
    }

    public function testTimezoneLookupPreservesTheConfiguredPathAndSilentMode(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('app.data_directory', sys_get_temp_dir() . '/runalyze-missing-' . bin2hex(random_bytes(8)));
        $container->setParameter('app.sqlite_mod_spatialite', 'missing-extension');
        $container->register(TimezoneLookup::class)
            ->setAutowired(true)
            ->setPublic(true)
            ->setArgument('$SilentExceptions', true);
        $container->compile(true);

        // @phpstan-ignore symfonyContainer.privateService (This isolated container explicitly registers the service as public.)
        $lookup = $container->get(TimezoneLookup::class);
        $this->assertInstanceOf(TimezoneLookup::class, $lookup);
        $this->assertFalse($lookup->isPossible());

        $lookup->silentExceptions(false);
        $this->expectException(TimezoneLookupException::class);
        $lookup->isPossible();
    }

    public function testPosterServicesUseConfiguredPaths(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('app.rsvg_path', '/configured/rsvg-convert');
        $container->setParameter('app.inkscape_path', '/configured/inkscape');
        $container->setParameter('app.python3_path', '/configured/python3');
        $container->setParameter('app.data_directory', '/configured/data');
        $container->register(ClockInterface::class, MockClock::class);
        $container->register(Availability::class)
            ->setAutowired(true)
            ->setPublic(true);
        $container->register(FileHandler::class)
            ->setAutowired(true)
            ->setPublic(true);
        $container->compile(true);

        $availability = $container->getDefinition(Availability::class);
        $this->assertSame('/configured/rsvg-convert', $availability->getArgument(0));
        $this->assertSame('/configured/inkscape', $availability->getArgument(1));
        $this->assertSame('/configured/python3', $availability->getArgument(2));
        $this->assertSame('/configured/data', $container->getDefinition(FileHandler::class)->getArgument(0));
    }
}
