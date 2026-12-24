<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Runalyze\Bundle\CoreBundle\Repository\AccountApiTokenRepository;

#[ORM\Table(name: 'account_api_token')]
#[ORM\UniqueConstraint(name: 'UNIQ_account_api_token_hash', columns: ['token_hash'])]
#[ORM\Index(name: 'IDX_account_api_token_account', columns: ['account_id'])]
#[ORM\Entity(repositoryClass: AccountApiTokenRepository::class)]
class AccountApiToken
{
    public const int MAX_NAME_LENGTH = 100;

    #[ORM\Column(name: 'id', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\Column(name: 'name', type: Types::STRING, length: self::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64)]
    private string $hash;

    #[ORM\Column(name: 'created_at', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $createdAt;

    #[ORM\Column(name: 'last_used_at', type: Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    private ?int $lastUsedAt = null;

    public function __construct(Account $account, string $name, string $hash, int $createdAt)
    {
        $this->account = $account;
        $this->name = $name;
        $this->hash = $hash;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?int
    {
        return $this->lastUsedAt;
    }

    public function setLastUsedAt(int $lastUsedAt): void
    {
        $this->lastUsedAt = $lastUsedAt;
    }
}
