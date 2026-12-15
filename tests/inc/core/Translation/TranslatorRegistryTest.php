<?php

declare(strict_types=1);

namespace Runalyze\Tests\Translation;

use Runalyze\Configuration;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyAccountFixture;
use Runalyze\Translation\LegacyTranslationScope;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use SessionAccountHandler;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TranslatorRegistryTest extends \PHPUnit\Framework\TestCase
{
    protected ?TranslatorInterface $originalTranslator = null;

    protected function setUp(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $this->originalTranslator = $property->getValue();
    }

    protected function tearDown(): void
    {
        $registry = new \ReflectionClass(TranslatorRegistry::class);
        $property = $registry->getProperty('translator');
        $property->setValue(null, $this->originalTranslator);
    }

    public function testModernProductionCodeDoesNotReferenceRegistry(): void
    {
        $root = dirname(__DIR__, 4);
        $files = new Finder()
            ->files()
            ->in([$root . '/src', $root . '/plugins'])
            ->name('*.php')
            ->contains('/\bTranslatorRegistry\b/');

        $this->assertSame([], array_keys(iterator_to_array($files)), 'Modern production code must use dependency injection instead of the legacy translator registry.');
    }

    public function testHasReturnsFalseWithoutRegistration(): void
    {
        TranslatorRegistry::reset();

        $this->assertFalse(TranslatorRegistry::has());
    }

    public function testTranslatorThrowsWithoutRegistration(): void
    {
        TranslatorRegistry::reset();

        $this->expectException(\LogicException::class);

        TranslatorRegistry::translator();
    }

    public function testResetReleasesRegisteredTranslatorAndAllowsNewRegistration(): void
    {
        $firstTranslator = new FakeTranslator();
        TranslatorRegistry::set($firstTranslator);

        TranslatorRegistry::reset();
        $this->assertFalse(TranslatorRegistry::has());

        $secondTranslator = new FakeTranslator();
        TranslatorRegistry::set($secondTranslator);

        $this->assertSame($secondTranslator, TranslatorRegistry::translator());
        $this->assertNotSame($firstTranslator, TranslatorRegistry::translator());
    }

    public function testScopedTranslatorIsReleasedWhenNoTranslatorWasPreviouslyRegistered(): void
    {
        TranslatorRegistry::reset();
        $translator = new FakeTranslator();
        $scope = new LegacyTranslationScope();

        $result = $scope->run(function () use ($translator): string {
            $this->assertSame($translator, TranslatorRegistry::translator());

            return 'rendered';
        }, $translator);

        $this->assertSame('rendered', $result);
        $this->assertFalse(TranslatorRegistry::has());
    }

    public function testNestedScopeRestoresTranslatorAndConfigurationAfterException(): void
    {
        $scope = new LegacyTranslationScope();
        $visitor = new FakeTranslator();
        $owner = new FakeTranslator();
        $otherOwner = new FakeTranslator();
        $failure = new RuntimeException('Rendering failed');

        $scope->run(function () use ($scope, $visitor, $owner, $otherOwner, $failure): void {
            TranslatorRegistry::set($visitor);
            $visitorData = Configuration::Data();
            $visitorData->updateHRmax(185);

            $scope->run(function () use ($scope, $owner, $otherOwner, $failure): void {
                $this->assertFalse(TranslatorRegistry::has());
                TranslatorRegistry::set($owner);
                $ownerData = Configuration::Data();
                $this->assertSame(200, $ownerData->HRmax());
                $ownerData->updateHRmax(190);

                $caughtException = null;
                try {
                    $scope->run(function () use ($otherOwner, $failure): never {
                        $this->assertFalse(TranslatorRegistry::has());
                        TranslatorRegistry::set($otherOwner);
                        $data = Configuration::Data();
                        $this->assertSame(200, $data->HRmax());
                        $data->updateHRmax(195);

                        throw $failure;
                    });
                } catch (RuntimeException $runtimeException) {
                    $caughtException = $runtimeException;
                }

                $this->assertSame($failure, $caughtException);
                $this->assertSame($owner, TranslatorRegistry::translator());
                $this->assertSame($ownerData, Configuration::Data());
                $this->assertSame(190, Configuration::Data()->HRmax());
            });

            $this->assertSame($visitor, TranslatorRegistry::translator());
            $this->assertSame($visitorData, Configuration::Data());
            $this->assertSame(185, Configuration::Data()->HRmax());
        });
    }

    public function testNestedAccountFixturesRestorePreviousStateAfterException(): void
    {
        $visitorId = SessionAccountHandler::getId();
        $ownerId = $visitorId + 10;
        $visitorLanguage = SessionAccountHandler::getLanguage();
        $failure = new RuntimeException('Rendering failed');

        $result = LegacyAccountFixture::runWithId($ownerId, function () use ($visitorId, $ownerId, $visitorLanguage, $failure): int {
            $this->assertSame($ownerId, SessionAccountHandler::getId());
            $this->assertSame($visitorLanguage, SessionAccountHandler::getLanguage());
            $caughtException = null;
            try {
                LegacyAccountFixture::runWithId($visitorId + 20, function () use ($visitorId, $failure): never {
                    $this->assertSame($visitorId + 20, SessionAccountHandler::getId());

                    throw $failure;
                });
            } catch (RuntimeException $runtimeException) {
                $caughtException = $runtimeException;
            }

            $this->assertSame($failure, $caughtException);

            return SessionAccountHandler::getId();
        });

        $this->assertSame($ownerId, $result);
        $this->assertSame($visitorId, SessionAccountHandler::getId());
        $this->assertSame($visitorLanguage, SessionAccountHandler::getLanguage());
    }

    public function testSetRegistersTranslator(): void
    {
        $translator = new FakeTranslator();

        TranslatorRegistry::set($translator);

        $this->assertTrue(TranslatorRegistry::has());
        $this->assertSame($translator, TranslatorRegistry::translator());
    }
}
