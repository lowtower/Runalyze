<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller\Internal\Service;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Runalyze\Bundle\CoreBundle\Controller\Internal\Service\WeatherController;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Import\WeatherForecast;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Exception\TooOldForCurrentConditionsException;
use RuntimeException;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class WeatherControllerClassifyExceptionTest extends TestCase
{
    private function classify(Throwable $exception): string
    {
        $controller = new WeatherController(
            $this->createStub(TranslatorInterface::class),
            $this->createStub(WeatherForecast::class),
            $this->createStub(ConfigurationManager::class)
        );

        $reflectionMethod = new ReflectionMethod(WeatherController::class, 'classifyException');

        return $reflectionMethod->invoke($controller, $exception);
    }

    public function testTooOldForCurrentConditionsExceptionIsClassifiedAsTooOld(): void
    {
        $this->assertSame(
            'too_old',
            $this->classify(new TooOldForCurrentConditionsException('activity is too old'))
        );
    }

    private function httpExceptionWithStatus(int $statusCode): HttpExceptionInterface
    {
        $mockResponse = new MockResponse('', [
            'http_code' => $statusCode,
        ]);

        try {
            $mockResponse->getContent();
        } catch (HttpExceptionInterface $exception) {
            return $exception;
        }

        throw new RuntimeException('Expected an HTTP exception.');
    }

    public function testSymfonyHttpExceptionWithStatusCode401IsClassifiedAsAuthFailed(): void
    {
        $this->assertSame('auth_failed', $this->classify($this->httpExceptionWithStatus(401)));
    }

    public function testSymfonyHttpExceptionWithStatusCode403IsClassifiedAsAuthFailed(): void
    {
        $this->assertSame('auth_failed', $this->classify($this->httpExceptionWithStatus(403)));
    }

    public function testSymfonyHttpExceptionWithStatusCode429IsClassifiedAsRateLimited(): void
    {
        $this->assertSame('rate_limited', $this->classify($this->httpExceptionWithStatus(429)));
    }

    public function testGenericThrowableIsClassifiedAsRequestFailed(): void
    {
        $this->assertSame('request_failed', $this->classify(new RuntimeException('unexpected failure')));
    }
}
