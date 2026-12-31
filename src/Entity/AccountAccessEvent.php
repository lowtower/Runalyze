<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AccountAccessEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'account_access_event')]
#[ORM\Entity(repositoryClass: AccountAccessEventRepository::class)]
class AccountAccessEvent
{
    // Account ids are positive. Zero identifies an action by a server operator.
    public const int ACTOR_OPERATOR = 0;

    public const string ACTION_SUSPENDED = 'suspended';

    public const string ACTION_RESTORED = 'restored';

    public const string ACTION_SWITCH_STARTED = 'switch_started';

    public const string ACTION_SWITCH_ENDED = 'switch_ended';

    public const string ACTION_TWO_FACTOR_DISABLED = 'two_factor_disabled';

    public const string ACTION_API_TOKEN_REVOKED = 'api_token_revoked';

    public const string ACTION_PROMOTED = 'promoted';

    public const string ACTION_DEMOTED = 'demoted';

    public const string ACTION_ACTIVATION_RESENT = 'activation_resent';

    public const string ACTION_DELETED = 'deleted';

    #[ORM\Column(name: 'id', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\Column(name: 'account_id', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $accountId;

    #[ORM\Column(name: 'actor_id', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $actorId;

    #[ORM\Column(name: 'action', type: Types::STRING, length: 20)]
    private string $action;

    #[ORM\Column(name: 'created_at', type: Types::INTEGER, options: [
        'unsigned' => true,
    ])]
    private int $createdAt;

    public function __construct(int $accountId, int $actorId, string $action, int $createdAt)
    {
        $this->accountId = $accountId;
        $this->actorId = $actorId;
        $this->action = $action;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccountId(): int
    {
        return $this->accountId;
    }

    public function getActorId(): int
    {
        return $this->actorId;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }
}
