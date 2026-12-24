<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use InvalidArgumentException;
use OTPHP\TOTP;
use SensitiveParameter;
use Symfony\Component\Clock\ClockInterface;

final readonly class TotpAuthenticator
{
    private const string ISSUER = 'Runalyze';

    /**
     * 160 bits, as recommended by RFC 4226.
     */
    private const int SECRET_BYTES = 20;

    private const int PERIOD = 30;

    /**
     * Compensates for clock differences and slow typing.
     */
    private const int ACCEPTED_ADJACENT_TIMESTEPS = 1;

    public function __construct(
        private ClockInterface $clock,
    ) {}

    public function generateSecret(): string
    {
        return TOTP::generate($this->clock, self::SECRET_BYTES)->getSecret();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getProvisioningUri(#[SensitiveParameter] string $secret, string $username): string
    {
        if ($secret === '' || $username === '') {
            throw new InvalidArgumentException('Secret and username must not be empty.');
        }

        $totp = TOTP::createFromSecret($secret, $this->clock);
        $totp->setLabel($username);
        $totp->setIssuer(self::ISSUER);

        return $totp->getProvisioningUri();
    }

    /**
     * @return ?int the time step the code belongs to, null if the code is not valid now
     */
    public function findTimestep(#[SensitiveParameter] string $secret, #[SensitiveParameter] string $code): ?int
    {
        if ($secret === '') {
            return null;
        }

        $totp = TOTP::createFromSecret($secret, $this->clock);
        $currentTimestep = intdiv($this->clock->now()->getTimestamp(), self::PERIOD);

        for ($offset = -self::ACCEPTED_ADJACENT_TIMESTEPS; $offset <= self::ACCEPTED_ADJACENT_TIMESTEPS; ++$offset) {
            $timestep = max(0, $currentTimestep + $offset);
            if (hash_equals($totp->at($timestep * self::PERIOD), $code)) {
                return $timestep;
            }
        }

        return null;
    }
}
