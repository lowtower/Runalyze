<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

final class ClientIpRateLimitKey
{
    /**
     * Keep Symfony's IPv6 /64 grouping while sharing the quota across localized paths.
     *
     * @param array<string, mixed> $arguments
     */
    public static function resolve(array $arguments, Request $request): string
    {
        $ip = $request->getClientIp() ?? 'unknown';

        $network = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? IpUtils::anonymize($ip, 0, 8) : $ip;

        return hash('sha256', $network);
    }
}
