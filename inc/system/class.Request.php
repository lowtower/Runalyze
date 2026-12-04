<?php

/**
 * This file contains class::Request
 * @package Runalyze\System
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @author Hannes Christiansen
 * @package Runalyze\System
 * @deprecated since v3.1
 */
class Request
{
    private static ?RequestStack $RequestStack = null;

    public static function setRequestStack(RequestStack $requestStack): void
    {
        self::$RequestStack = $requestStack;
    }

    private static function current(): ?SymfonyRequest
    {
        return self::$RequestStack?->getCurrentRequest();
    }

    public static function sharedAccountId(): ?int
    {
        return SharedAthleteRequest::accountId(self::current());
    }
}
