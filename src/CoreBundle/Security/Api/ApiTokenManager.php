<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\Api;

use Doctrine\ORM\EntityManagerInterface;
use Random\Randomizer;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountApiToken;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;
use SensitiveParameter;
use Symfony\Component\Clock\ClockInterface;

final readonly class ApiTokenManager
{
    private const string TOKEN_PREFIX = 'runalyze_';

    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    private const int LENGTH = 40;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountApiTokenRepository $repository,
        private ClockInterface $clock,
    ) {}

    /**
     * @return string the token, which cannot be read again later
     */
    public function create(Account $account, string $name): string
    {
        $token = self::TOKEN_PREFIX . new Randomizer()->getBytesFromString(self::ALPHABET, self::LENGTH);
        $this->entityManager->persist(new AccountApiToken($account, $name, $this->hash($token), $this->clock->now()->getTimestamp()));
        $this->entityManager->flush();

        return $token;
    }

    public function isToken(#[SensitiveParameter] string $credentials): bool
    {
        return preg_match('/\A' . self::TOKEN_PREFIX . '[A-Za-z0-9]{' . self::LENGTH . '}\z/', $credentials) === 1;
    }

    public function use(Account $account, #[SensitiveParameter] string $token): bool
    {
        $apiToken = $this->repository->findOneByHash($account, $this->hash($token));
        if (! $apiToken instanceof AccountApiToken) {
            return false;
        }

        $apiToken->setLastUsedAt($this->clock->now()->getTimestamp());
        $this->entityManager->flush();

        return true;
    }

    /**
     * @return bool false if the account has no such token
     */
    public function revoke(Account $account, int $id): bool
    {
        $apiToken = $this->repository->findOneForAccount($account, $id);
        if (! $apiToken instanceof AccountApiToken) {
            return false;
        }

        $this->entityManager->remove($apiToken);
        $this->entityManager->flush();

        return true;
    }

    /**
     * The tokens are random and long enough to make a slow password hash unnecessary.
     */
    private function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
