<?php

declare(strict_types=1);

namespace App\Component\Account;

use App\Component\Installation\InstallationFailed;
use App\Entity\Account;
use App\Entity\Installation;
use App\Repository\AccountRepository;
use Doctrine\DBAL\Exception as DatabaseException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final readonly class FirstAdministrator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountRepository $accounts,
        private Registration $registration,
        private ValidatorInterface $validator,
        #[Autowire(param: 'app.database_prefix')]
        private string $databasePrefix,
        #[Autowire('%env(default::trim:file:INSTALL_SETUP_SECRET_FILE)%')]
        #[SensitiveParameter]
        private ?string $setupSecret,
    ) {}

    public function isPending(): bool
    {
        try {
            $schema = $this->entityManager->getConnection()->createSchemaManager();
            if (! $schema->tablesExist([$this->databasePrefix . 'installation', $this->databasePrefix . 'account'])) {
                return false;
            }

            return $this->entityManager->find(Installation::class, 1)?->isPending() === true
                && $this->accounts->count([]) === 0;
        } catch (DatabaseException) {
            throw InstallationFailed::databaseInspectionFailed();
        }
    }

    public function isWebSetupEnabled(): bool
    {
        return $this->setupSecret !== null && strlen($this->setupSecret) >= 32;
    }

    public function matchesSetupSecret(#[SensitiveParameter] string $secret): bool
    {
        return $this->setupSecret !== null && $this->isWebSetupEnabled() && hash_equals($this->setupSecret, $secret);
    }

    public function blocksPublicRegistration(): bool
    {
        if (! $this->isWebSetupEnabled()) {
            return false;
        }

        // Counting accounts avoids introspecting the schema on every registration request.
        try {
            return $this->accounts->count([]) === 0;
        } catch (TableNotFoundException) {
            return true;
        }
    }

    public function prepare(): void
    {
        $this->entityManager->persist(new Installation());
        $this->entityManager->flush();
    }

    public function acceptsCredentials(#[SensitiveParameter] Account $account): bool
    {
        $password = $account->getPlainPassword();

        return strlen($password) >= 8
            && ! str_contains($password, "\0")
            && strlen($password) <= 72
            && strlen($account->getMail()) <= 100
            && $this->validator->validateProperty($account, 'username')->count() === 0
            && $this->validator->validateProperty($account, 'mail')->count() === 0
            && $this->validator->validateProperty($account, 'plainPassword')->count() === 0;
    }

    /**
     * @throws InstallationFailed if the administrator cannot be created
     */
    public function create(#[SensitiveParameter] Account $account, string $locale): bool
    {
        if (! $this->acceptsCredentials($account)) {
            return false;
        }

        try {
            return $this->entityManager->wrapInTransaction(function () use ($account, $locale): bool {
                // The conditional update claims the single installation row until commit.
                // Rollback restores the pending state along with all account changes.
                $claimed = $this->entityManager->createQuery(
                    'UPDATE ' . Installation::class . ' i SET i.pending = false WHERE i.id = 1 AND i.pending = true'
                )->execute();

                if ($claimed !== 1) {
                    return false;
                }

                // Roll back the claim if an account appeared since schema preparation.
                if ($this->accounts->count([]) !== 0) {
                    throw new InstallationFailed('First administrator setup requires an empty account table.');
                }

                $account->setRole(UserRole::Admin)->removeActivationHash();
                $this->registration->setAccount($account);
                $this->registration->setLocale($locale);
                $this->registration->setPassword($account->getPlainPassword());

                $account->setPlainPassword('');
                $this->registration->registerAccount();

                return true;
            });
        } catch (DatabaseException|LogicException $e) {
            throw new InstallationFailed('Could not create the first administrator. Check the database before retrying the pending setup.', previous: $e);
        }
    }
}
