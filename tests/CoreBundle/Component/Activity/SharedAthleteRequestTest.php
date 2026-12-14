<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\Timezone;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\LegacyTranslationScope;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use SessionAccountHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class SharedAthleteRequestTest extends TestCase
{
    public function testAccountScopeFollowsTheCurrentRequestAndRestoresAfterAnException(): void
    {
        $visitorId = SessionAccountHandler::getId();
        $ownerId = $visitorId + 10;
        $outer = Request::create('/athlete/outer');
        $inner = Request::create('/athlete/inner');
        $stack = new RequestStack([$outer]);
        $shared = new SharedAthleteRequest($stack, new LegacyTranslationScope());
        $failure = new RuntimeException('Rendering failed');

        $accountId = $shared->render($outer, $ownerId, function () use ($stack, $inner, $shared, $failure, $visitorId): int {
            $stack->push($inner);
            try {
                $this->assertSame($visitorId, SessionAccountHandler::getId());

                try {
                    $shared->render($inner, $visitorId + 20, function () use ($failure, $visitorId): never {
                        $this->assertSame($visitorId + 20, SessionAccountHandler::getId());

                        throw $failure;
                    });
                } catch (RuntimeException $exception) {
                    $this->assertSame($failure, $exception);
                }

                $this->assertSame($visitorId, SessionAccountHandler::getId());
            } finally {
                $stack->pop();
            }

            return SessionAccountHandler::getId();
        });

        $this->assertSame($ownerId, $accountId);
        $this->assertSame($visitorId, SessionAccountHandler::getId());
    }

    public function testOwnerTimezoneAndTranslatorAreRestoredAcrossNestedRendering(): void
    {
        $outer = Request::create('/athlete/outer');
        $inner = Request::create('/athlete/inner');
        $stack = new RequestStack([$outer]);
        $scope = new LegacyTranslationScope();
        $shared = new SharedAthleteRequest($stack, $scope);
        $previousTimezone = date_default_timezone_get();
        $visitor = new FakeTranslator();
        $owner = new FakeTranslator();
        $otherOwner = new FakeTranslator();
        $failure = new RuntimeException('Rendering failed');

        try {
            date_default_timezone_set('America/New_York');
            $scope->run(function () use ($shared, $stack, $outer, $inner, $visitor, $owner, $otherOwner, $failure): void {
                TranslatorRegistry::set($visitor);
                $shared->renderForOwner($outer, 10, Timezone::BERLIN, $owner, function () use ($shared, $stack, $inner, $owner, $otherOwner, $failure): void {
                    $this->assertSame('Europe/Berlin', date_default_timezone_get());
                    $this->assertSame($owner, TranslatorRegistry::translator());
                    $this->assertSame(10, SessionAccountHandler::getId());
                    $stack->push($inner);

                    try {
                        $shared->renderForOwner($inner, 20, Timezone::TOKYO, $otherOwner, function () use ($otherOwner, $failure): never {
                            $this->assertSame('Asia/Tokyo', date_default_timezone_get());
                            $this->assertSame($otherOwner, TranslatorRegistry::translator());
                            $this->assertSame(20, SessionAccountHandler::getId());

                            throw $failure;
                        });
                    } catch (RuntimeException $runtimeException) {
                        $this->assertSame($failure, $runtimeException);
                    } finally {
                        $stack->pop();
                    }

                    $this->assertSame('Europe/Berlin', date_default_timezone_get());
                    $this->assertSame($owner, TranslatorRegistry::translator());
                    $this->assertSame(10, SessionAccountHandler::getId());
                });

                $this->assertSame('America/New_York', date_default_timezone_get());
                $this->assertSame($visitor, TranslatorRegistry::translator());

                $shared->renderForOwner($outer, 10, -1, $owner, function (): void {
                    $this->assertSame('UTC', date_default_timezone_get());
                });
                $this->assertSame('America/New_York', date_default_timezone_get());
            });
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    public function testNestedRenderingRestoresLegacyTranslatorAndMutableConfiguration(): void
    {
        $outer = Request::create('/athlete/outer');
        $inner = Request::create('/athlete/inner');
        $stack = new RequestStack([$outer]);
        $scope = new LegacyTranslationScope();
        $shared = new SharedAthleteRequest($stack, $scope);
        $failure = new RuntimeException('Rendering failed');

        $scope->run(function () use ($shared, $stack, $outer, $inner, $failure): void {
            $visitorTranslator = new FakeTranslator();
            TranslatorRegistry::set($visitorTranslator);

            $visitorData = Configuration::Data();
            $visitorData->updateHRmax(185);

            $shared->render($outer, 10, function () use ($shared, $stack, $inner, $failure): void {
                $this->assertFalse(TranslatorRegistry::has());

                $ownerTranslator = new FakeTranslator();
                TranslatorRegistry::set($ownerTranslator);

                $ownerData = Configuration::Data();
                $this->assertSame(200, $ownerData->HRmax());
                $ownerData->updateHRmax(190);

                $caughtException = null;
                $stack->push($inner);

                try {
                    $shared->render($inner, 20, function () use ($failure): never {
                        $this->assertFalse(TranslatorRegistry::has());

                        TranslatorRegistry::set(new FakeTranslator());
                        $data = Configuration::Data();
                        $this->assertSame(200, $data->HRmax());
                        $data->updateHRmax(195);

                        throw $failure;
                    });
                } catch (RuntimeException $runtimeException) {
                    $caughtException = $runtimeException;
                } finally {
                    $stack->pop();
                }

                $this->assertSame($failure, $caughtException);
                $this->assertSame($ownerTranslator, TranslatorRegistry::translator());
                $this->assertSame($ownerData, Configuration::Data());
                $this->assertSame(190, Configuration::Data()->HRmax());
            });

            $this->assertSame($visitorTranslator, TranslatorRegistry::translator());
            $this->assertSame($visitorData, Configuration::Data());
            $this->assertSame(185, Configuration::Data()->HRmax());
        });
    }
}
