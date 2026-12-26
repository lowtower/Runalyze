<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Entity;

use DateInvalidTimeZoneException;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Exception;
use LogicException;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Common\IdentifiableEntityInterface;
use Runalyze\Bundle\CoreBundle\Entity\Common\RequiredIdTrait;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Validator\Constraints as RunalyzeAssert;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\LegacyPasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use ValueError;

#[ORM\Table(name: 'account')]
#[ORM\UniqueConstraint(name: 'username', columns: ['username'])]
#[ORM\UniqueConstraint(name: 'mail', columns: ['mail'])]
#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[UniqueEntity('mail', message: 'This mail address is already in use')]
#[UniqueEntity('username', message: 'This username is already in use')]
class Account implements UserInterface, LegacyPasswordAuthenticatedUserInterface, EquatableInterface, IdentifiableEntityInterface
{
    use RequiredIdTrait;

    /**
     * @var int [s]
     */
    private const int DELETION_HASH_LIFETIME = 86400;

    #[Assert\Length(min: 8, minMessage: 'Your password must be at least {{ limit }} characters long')]
    private ?string $plainPassword = null;

    #[ORM\Column(name: 'id', type: \Doctrine\DBAL\Types\Types::INTEGER, precision: 10, unique: true, nullable: false, options: [
        'unsigned' => true,
    ])]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?int $id = null;

    #[ORM\Column(name: 'username', type: \Doctrine\DBAL\Types\Types::STRING, length: 60, unique: true, nullable: false)]
    #[Assert\NotBlank(message: 'You need to enter a username.')]
    #[Assert\Length(min: 3, max: 32, minMessage: 'Your username must be at least {{ limit }} characters long', maxMessage: 'Your username cannot be longer than {{ limit }} characters')]
    #[Assert\Regex(pattern: '#[^a-zA-Z0-9\.\_\-]#i', message: 'Besides digits and letters, only the following characters are allowed: . _ -', match: false)]
    private string $username = '';

    #[ORM\Column(name: 'name', type: \Doctrine\DBAL\Types\Types::STRING, length: 50, options: [
        'default' => '',
    ])]
    private string $name = '';

    #[ORM\Column(name: 'mail', type: \Doctrine\DBAL\Types\Types::STRING, length: 100, nullable: false)]
    #[Assert\NotBlank]
    #[Assert\Email(message: "The email '{{ value }}' is not a valid email.")]
    #[RunalyzeAssert\ContainsDisposableMailAddress]
    private string $mail = '';

    #[ORM\Column(name: 'language', type: \Doctrine\DBAL\Types\Types::STRING, length: 5, nullable: false, options: [
        'default' => 'en',
    ])]
    #[Assert\NotBlank]
    private string $language = 'en';

    /**
     * @see TimezoneIds
     */
    #[ORM\Column(name: 'timezone', type: \Doctrine\DBAL\Types\Types::SMALLINT, nullable: false, options: [
        'unsigned' => true,
        'default' => 0,
    ])]
    #[Assert\NotBlank]
    #[Assert\Type('int')]
    #[RunalyzeAssert\IsValidTimezone]
    private int $timezone = TimezoneIds::UTC;

    /**
     * @see Gender
     */
    #[ORM\Column(name: 'gender', type: 'tinyint', nullable: true, options: [
        'unsigned' => true,
    ])]
    #[Assert\Type('int')]
    private ?int $gender = Gender::None->value;

    #[ORM\Column(name: 'birthyear', type: \Doctrine\DBAL\Types\Types::SMALLINT, nullable: true, options: [
        'unsigned' => true,
    ])]
    #[Assert\Type('int')]
    private ?int $birthyear = null;

    #[ORM\Column(name: 'password', type: \Doctrine\DBAL\Types\Types::STRING, length: 255, nullable: false, options: [
        'default' => '',
    ])]
    private string $password = '';

    #[ORM\Column(name: 'salt', type: \Doctrine\DBAL\Types\Types::STRING, length: 64, nullable: false, options: [
        'fixed' => true,
        'default' => '',
    ])]
    private string $salt = '';

    /**
     * @var ?int [timestamp]
     */
    #[ORM\Column(name: 'registerdate', type: \Doctrine\DBAL\Types\Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    #[Assert\Type('int')]
    private ?int $registerdate = null;

    /**
     * @var ?int [timestamp]
     */
    #[ORM\Column(name: 'lastaction', type: \Doctrine\DBAL\Types\Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    #[Assert\Type('int')]
    private ?int $lastaction = null;

    #[ORM\Column(name: 'changepw_hash', type: \Doctrine\DBAL\Types\Types::STRING, length: 32, nullable: true, options: [
        'fixed' => true,
    ])]
    private ?string $changepwHash = null;

    /**
     * @var ?int [timestamp]
     */
    #[ORM\Column(name: 'changepw_timelimit', type: \Doctrine\DBAL\Types\Types::INTEGER, nullable: true, options: [
        'unsigned' => true,
    ])]
    private ?int $changepwTimelimit = null;

    #[ORM\Column(name: 'activation_hash', type: \Doctrine\DBAL\Types\Types::STRING, length: 32, nullable: true, options: [
        'fixed' => true,
    ])]
    private ?string $activationHash = null;

    #[ORM\Column(name: 'deletion_hash', type: \Doctrine\DBAL\Types\Types::STRING, length: 32, nullable: true, options: [
        'fixed' => true,
    ])]
    private ?string $deletionHash = null;

    #[ORM\Column(name: 'allow_mails', type: \Doctrine\DBAL\Types\Types::BOOLEAN)]
    #[Assert\Type('bool')]
    private bool $allowMails = true;

    #[ORM\Column(name: 'allow_support', type: \Doctrine\DBAL\Types\Types::BOOLEAN)]
    #[Assert\Type('bool')]
    private bool $allowSupport = false;

    #[ORM\Column(name: 'suspended', type: Types::BOOLEAN, options: [
        'default' => false,
    ])]
    private bool $suspended = false;

    #[ORM\Column(name: 'authentication_version', type: Types::INTEGER, options: [
        'unsigned' => true,
        'default' => 0,
    ])]
    private int $authenticationVersion = 0;

    /**
     * @var Collection<int, Sport>
     */
    #[ORM\OneToMany(targetEntity: Sport::class, mappedBy: 'account', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    protected Collection $sports;

    /**
     * @var Collection<int, Type>
     */
    #[ORM\OneToMany(targetEntity: Type::class, mappedBy: 'account', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    protected Collection $activityTypes;

    /**
     * @var Collection<int, Tag>
     */
    #[ORM\OneToMany(targetEntity: Tag::class, mappedBy: 'account', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    #[ORM\OrderBy([
        'tag' => \SortDirection::Ascending,
    ])]
    protected Collection $tags;

    /**
     * @var Collection<int, Equipment>
     */
    #[ORM\OneToMany(targetEntity: Equipment::class, mappedBy: 'account', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    protected Collection $equipment;

    /**
     * @var Collection<int, EquipmentType>
     */
    #[ORM\OneToMany(targetEntity: EquipmentType::class, mappedBy: 'account', cascade: ['persist'], fetch: 'EXTRA_LAZY')]
    protected Collection $equipmentTypes;

    #[ORM\Column(name: 'role', type: 'tinyint', nullable: true, options: [
        'unsigned' => true,
    ])]
    private ?int $role = UserRole::User->value;

    /**
     * @throws Exception if no secure random source is available
     */
    public function __construct(int $registeredAt)
    {
        $this->initializeCollections();

        $this->setRegisterdate($registeredAt);
        $this->setLastAction($registeredAt);
        $this->setNewSalt();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /**
     * @throws LogicException if the account has no username
     */
    public function getUserIdentifier(): string
    {
        if ($this->username === '') {
            throw new LogicException('An account without username cannot be identified.');
        }

        return $this->username;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setMail(string $mail): self
    {
        $this->mail = $mail;

        return $this;
    }

    public function getMail(): string
    {
        return $this->mail;
    }

    public function setLanguage(string $language): self
    {
        $this->language = $language;

        return $this;
    }

    #[Assert\Type('string')]
    public function getLanguage(): string
    {
        return $this->language;
    }

    /**
     * @see TimezoneIds
     */
    public function setTimezone(int $id): self
    {
        $this->timezone = $id;

        return $this;
    }

    /**
     * @see TimezoneIds
     * @return int UTC if the stored timezone is unknown
     */
    public function getTimezone(): int
    {
        return isset(TimezoneIds::NAMES[$this->timezone]) ? $this->timezone : TimezoneIds::UTC;
    }

    /**
     * @throws DateInvalidTimeZoneException if the timezone is not available on this system
     */
    public function getDateTimeZone(): DateTimeZone
    {
        return new DateTimeZone(TimezoneIds::NAMES[$this->getTimezone()]);
    }

    public function setGender(Gender $gender): self
    {
        $this->gender = $gender->value;

        return $this;
    }

    public function getGender(): Gender
    {
        return Gender::tryFrom((int) $this->gender) ?? Gender::None;
    }

    public function knowsGender(): bool
    {
        return $this->getGender() !== Gender::None;
    }

    public function isMale(): bool
    {
        return $this->getGender() === Gender::Male;
    }

    public function isFemale(): bool
    {
        return $this->getGender() === Gender::Female;
    }

    public function setBirthyear(?int $birthYear): self
    {
        $this->birthyear = $birthYear;

        return $this;
    }

    public function getBirthyear(): ?int
    {
        return $this->birthyear;
    }

    public function knowsBirthYear(): bool
    {
        return $this->birthyear !== null;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPlainPassword(string $plainPassword): self
    {
        $this->plainPassword = $plainPassword;

        return $this;
    }

    public function getPlainPassword(): string
    {
        return $this->plainPassword ?? '';
    }

    /**
     * @throws Exception if no secure random source is available
     */
    public function setNewSalt(): self
    {
        return $this->setSalt(self::getRandomHash(32));
    }

    public function setSalt(string $salt): self
    {
        $this->salt = $salt;

        return $this;
    }

    public function getSalt(): string
    {
        return $this->salt;
    }

    /**
     * @return string hash of length 2*$bytes
     * @param int<1, max> $bytes
     *
     * @throws Exception if no secure random source is available
     */
    public static function getRandomHash(int $bytes = 16): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * @param int $registerDate [timestamp]
     */
    public function setRegisterdate(int $registerDate): self
    {
        $this->registerdate = $registerDate;

        return $this;
    }

    /**
     * @return ?int [timestamp]
     */
    public function getRegisterdate(): ?int
    {
        return $this->registerdate;
    }

    /**
     * @param int $lastAction [timestamp]
     */
    public function setLastAction(int $lastAction): self
    {
        $this->lastaction = $lastAction;

        return $this;
    }

    /**
     * @return ?int [timestamp]
     */
    public function getLastAction(): ?int
    {
        return $this->lastaction;
    }

    /**
     * @throws Exception if no secure random source is available
     */
    public function setNewChangePasswordHash(int $requestedAt): self
    {
        $this->setChangepwHash(self::getRandomHash(16));
        $this->setChangepwTimelimit($requestedAt + 86400);

        return $this;
    }

    public function hasValidChangePasswordHashAt(int $timestamp): bool
    {
        return $this->changepwHash !== null && $this->changepwHash !== ''
            && $this->changepwTimelimit !== null && $timestamp < $this->changepwTimelimit;
    }

    public function removeChangePasswordHash(): self
    {
        $this->setChangepwHash(null);
        $this->setChangepwTimelimit(null);

        return $this;
    }

    /**
     * Links that were sent before a change of the password or mail address must not work afterwards.
     */
    public function removeRequestedLinks(): self
    {
        $this->removeChangePasswordHash();

        return $this->setDeletionHash(null);
    }

    public function setChangepwHash(?string $changepwHash): self
    {
        $this->changepwHash = $changepwHash;

        return $this;
    }

    public function getChangepwHash(): ?string
    {
        return $this->changepwHash;
    }

    public function setChangepwTimelimit(?int $changepwTimelimit): self
    {
        $this->changepwTimelimit = $changepwTimelimit;

        return $this;
    }

    public function getChangepwTimelimit(): ?int
    {
        return $this->changepwTimelimit;
    }

    /**
     * @throws Exception if no secure random source is available
     */
    public function setNewActivationHash(): self
    {
        return $this->setActivationHash(self::getRandomHash(16));
    }

    public function removeActivationHash(): self
    {
        $this->setActivationHash(null);

        return $this;
    }

    public function setActivationHash(?string $activationHash): self
    {
        $this->activationHash = $activationHash;

        return $this;
    }

    public function getActivationHash(): ?string
    {
        return $this->activationHash;
    }

    public function isActivated(): bool
    {
        return $this->activationHash === null || $this->activationHash === '';
    }

    public function isSuspended(): bool
    {
        return $this->suspended;
    }

    public function setSuspended(bool $suspended): self
    {
        $this->suspended = $suspended;

        return $this;
    }

    public function getAuthenticationVersion(): int
    {
        return $this->authenticationVersion;
    }

    public function setAuthenticationVersion(int $authenticationVersion): self
    {
        $this->authenticationVersion = $authenticationVersion;

        return $this;
    }

    /**
     * The hash starts with its expiration time, so that no additional column is needed. Changing the time
     * in a link has no effect, because the complete hash is compared with the stored one.
     *
     * @throws Exception if no secure random source is available
     */
    public function setNewDeletionHash(int $requestedAt): self
    {
        return $this->setDeletionHash(sprintf('%08x', $requestedAt + self::DELETION_HASH_LIFETIME) . self::getRandomHash(12));
    }

    /**
     * Hashes without expiration time from previous versions are rejected as well.
     */
    public function hasValidDeletionHashAt(int $timestamp): bool
    {
        if ($this->deletionHash === null || $this->deletionHash === '') {
            return false;
        }

        $expiresAt = (int) hexdec(substr($this->deletionHash, 0, 8));

        return $timestamp < $expiresAt && $expiresAt <= $timestamp + self::DELETION_HASH_LIFETIME;
    }

    public function setDeletionHash(?string $deletionHash): self
    {
        $this->deletionHash = $deletionHash;

        return $this;
    }

    public function getDeletionHash(): ?string
    {
        return $this->deletionHash;
    }

    public function setAllowMails(bool $flag): self
    {
        $this->allowMails = $flag;

        return $this;
    }

    public function getAllowMails(): bool
    {
        return $this->allowMails;
    }

    public function setAllowSupport(bool $flag): self
    {
        $this->allowSupport = $flag;

        return $this;
    }

    public function getAllowSupport(): bool
    {
        return $this->allowSupport;
    }

    public function setRole(UserRole $role): self
    {
        $this->role = $role->value;

        return $this;
    }

    /**
     * @return UserRole|null null if no known role is stored
     */
    public function getRole(): ?UserRole
    {
        return UserRole::tryFrom($this->role ?? 0);
    }

    /**
     * @return array<int, string>
     * @throws ValueError if the stored role is unknown
     */
    public function getRoles(): array
    {
        return [UserRole::from($this->role ?? UserRole::User->value)->securityRole()];
    }

    /**
     * @return Collection<int, Sport>
     */
    public function getSports(): Collection
    {
        return $this->sports;
    }

    /**
     * @return Collection<int, Type>
     */
    public function getActivityTypes(): Collection
    {
        return $this->activityTypes;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * @return Collection<int, Equipment>
     */
    public function getEquipment(): Collection
    {
        return $this->equipment;
    }

    /**
     * @return Collection<int, EquipmentType>
     */
    public function getEquipmentTypes(): Collection
    {
        return $this->equipmentTypes;
    }

    /**
     * Intentionally leaves out the plain password, so that it never ends up in the session.
     *
     * @return array{id: ?int, username: string, mail: string, password: string, salt: string, activationHash: ?string, language: string, role: ?int, allowSupport: bool, suspended: bool, authenticationVersion: int}
     */
    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'mail' => $this->mail,
            'password' => $this->password,
            'salt' => $this->salt,
            'activationHash' => $this->activationHash,
            'language' => $this->language,
            'role' => $this->role,
            'allowSupport' => $this->allowSupport,
            'suspended' => $this->suspended,
            'authenticationVersion' => $this->authenticationVersion,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        $this->initializeCollections();

        $this->id = $data['id'] ?? null;
        $this->username = $data['username'] ?? '';
        $this->mail = $data['mail'] ?? '';
        $this->password = $data['password'] ?? '';
        $this->salt = $data['salt'] ?? '';
        $this->activationHash = $data['activationHash'] ?? null;
        $this->language = $data['language'] ?? 'en';
        $this->role = $data['role'] ?? UserRole::User->value;
        $this->allowSupport = $data['allowSupport'] ?? false;
        $this->suspended = $data['suspended'] ?? false;
        $this->authenticationVersion = $data['authenticationVersion'] ?? 0;
    }

    public function isEnabled(): bool
    {
        return $this->isActivated() && ! $this->suspended;
    }

    private function initializeCollections(): void
    {
        $this->sports = new ArrayCollection();
        $this->activityTypes = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $this->equipment = new ArrayCollection();
        $this->equipmentTypes = new ArrayCollection();
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
        && $this->id === $user->getId()
        && $this->username === $user->getUsername()
        && $this->password === $user->getPassword()
        && $this->salt === $user->getSalt()
        && $this->getRole() === $user->getRole()
        && $this->suspended === $user->isSuspended()
        && $this->authenticationVersion === $user->getAuthenticationVersion();
    }
}
