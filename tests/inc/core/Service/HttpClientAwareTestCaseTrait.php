<?php

declare(strict_types=1);

namespace Runalyze\Tests\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;

trait HttpClientAwareTestCaseTrait
{
    /**
     * @param list<ResponseInterface> $responses
     */
    protected function getMockForResponses(array $responses): Client
    {
        $mock = new MockHandler($responses);
        $handler = HandlerStack::create($mock);

        return new Client([
            'handler' => $handler,
        ]);
    }
}
