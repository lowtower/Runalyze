<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Runalyze\Bundle\CoreBundle\Repository\AccountTwoFactorRepository;
use SensitiveParameter;

/**
 * Kept outside of the account so that neither account backups nor every loaded account contain it.
 */
#[ORM\Table(name: 'account_two_factor')]
#[ORM\Entity(repositoryClass: AccountTwoFactorRepository::class)]
class AccountTwoFactor
{
    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\Column(name: 'secret', type: Types::STRING, length: 255)]
    private string $encryptedSecret;

    /**
     * @var list<string>
     */
    #[ORM\Column(name: 'recovery_code_hashes', type: Types::JSON)]
    private array $recoveryCodeHashes;

    #[ORM\Column(name: 'last_used_timestep', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $lastUsedTimestep;

    #[ORM\Column(name: 'enabled_at', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $enabledAt;

    /**
     * @param list<string> $recoveryCodeHashes
     */
    public function __construct(
        Account $account,
        #[SensitiveParameter]
        string $encryptedSecret,
        array $recoveryCodeHashes,
        int $lastUsedTimestep,
        int $enabledAt,
    ) {
        $this->account = $account;
        $this->encryptedSecret = $encryptedSecret;
        $this->recoveryCodeHashes = $recoveryCodeHashes;
        $this->lastUsedTimestep = $lastUsedTimestep;
        $this->enabledAt = $enabledAt;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getEncryptedSecret(): string
    {
        return $this->encryptedSecret;
    }

    public function getEnabledAt(): int
    {
        return $this->enabledAt;
    }

    public function countRecoveryCodes(): int
    {
        return count($this->recoveryCodeHashes);
    }

    /**
     * @param list<string> $recoveryCodeHashes
     */
    public function replaceRecoveryCodes(array $recoveryCodeHashes): void
    {
        $this->recoveryCodeHashes = $recoveryCodeHashes;
    }

    /**
     * @return bool false if the time step, or a later one, has been used before
     */
    public function useTimestep(int $timestep): bool
    {
        if ($timestep <= $this->lastUsedTimestep) {
            return false;
        }

        $this->lastUsedTimestep = $timestep;

        return true;
    }

    public function useRecoveryCode(string $hash): bool
    {
        $remaining = array_values(array_filter(
            $this->recoveryCodeHashes,
            static fn (string $storedHash): bool => ! hash_equals($storedHash, $hash)
        ));

        if (count($remaining) === count($this->recoveryCodeHashes)) {
            return false;
        }

        $this->recoveryCodeHashes = $remaining;

        return true;
    }
}
