<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Entity;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Account\UserRole;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Security\Core\User\UserInterface;
use ValueError;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class AccountTest extends TestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        $this->Account = new Account(1_700_000_000);
    }

    private function serializeAndRestore(): Account
    {
        $restored = unserialize(serialize($this->Account));

        $this->assertInstanceOf(Account::class, $restored);

        return $restored;
    }

    private function readPlainPasswordProperty(Account $account): ?string
    {
        return new ReflectionProperty(Account::class, 'plainPassword')->getValue($account);
    }

    public function testDefaultValues(): void
    {
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $this->Account->getSalt());

        $this->assertNull($this->Account->getChangepwHash());
        $this->assertNull($this->Account->getChangepwTimelimit());
        $this->assertNull($this->Account->getActivationHash());
        $this->assertNull($this->Account->getDeletionHash());
        $this->assertFalse($this->Account->knowsGender());
        $this->assertFalse($this->Account->knowsBirthYear());
        $this->assertNull($this->Account->getBirthyear());
    }

    public function testMailAndPlainPasswordAreEmptyForNewAccount(): void
    {
        $this->assertSame('', $this->Account->getMail());
        $this->assertSame('', $this->Account->getPlainPassword());
    }

    public function testPlainPasswordIsNotSetOnNewAccountSoThatLengthValidationSkipsIt(): void
    {
        $this->assertNull($this->readPlainPasswordProperty($this->Account));
    }

    public function testPlainPasswordCanBeSetAndRead(): void
    {
        $this->Account->setPlainPassword('plain-secret');

        $this->assertSame('plain-secret', $this->Account->getPlainPassword());
    }

    public function testAllowMailsDefaultsToTrue(): void
    {
        $this->assertTrue($this->Account->getAllowMails());
    }

    public function testNewAccountHasSaltOfSixtyFourHexCharacters(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->Account->getSalt());
    }

    public function testSetNewSaltReplacesSalt(): void
    {
        $previousSalt = $this->Account->getSalt();

        $this->Account->setNewSalt();

        $this->assertNotSame($previousSalt, $this->Account->getSalt());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->Account->getSalt());
    }

    public function testConstructorUsesTheExplicitTimestampForRegistrationAndLastAction(): void
    {
        $account = new Account(1_700_000_000);

        $this->assertSame(1_700_000_000, $account->getRegisterdate());
        $this->assertSame(1_700_000_000, $account->getLastAction());
    }

    public function testConstructorAndLastActionAcceptZeroAsAnExplicitTimestamp(): void
    {
        $account = new Account(0);
        $this->Account->setLastAction(0);

        $this->assertSame(0, $account->getRegisterdate());
        $this->assertSame(0, $account->getLastAction());
        $this->assertSame(0, $this->Account->getLastAction());
    }

    public function testSetLastActionStoresGivenTimestamp(): void
    {
        $this->Account->setLastAction(1_700_000_000);

        $this->assertSame(1_700_000_000, $this->Account->getLastAction());
    }

    public function testSettersReturnTheSameAccountForChaining(): void
    {
        $this->assertSame($this->Account, $this->Account->setUsername('chained'));
        $this->assertSame($this->Account, $this->Account->setMail('chained@example.test'));
        $this->assertSame($this->Account, $this->Account->setLanguage('de'));
        $this->assertSame($this->Account, $this->Account->setRole(UserRole::Admin));
    }

    public function testUserIdentifierIsTheUsername(): void
    {
        $this->Account->setUsername('johndoe');

        $this->assertSame('johndoe', $this->Account->getUserIdentifier());
        $this->assertSame('johndoe', $this->Account->getUsername());
    }

    public function testRestoredAccountHasNoPlainPassword(): void
    {
        $this->Account->setPlainPassword('plain-secret');

        $restored = $this->serializeAndRestore();

        $this->assertSame('', $restored->getPlainPassword());
    }

    public function testRestoredAccountLeavesPlainPasswordUnsetSoThatLengthValidationSkipsIt(): void
    {
        $this->Account->setPlainPassword('plain-secret');

        $restored = $this->serializeAndRestore();

        $this->assertNull($this->readPlainPasswordProperty($restored));
    }

    public function testSerializingDoesNotChangePlainPasswordOfTheOriginalAccount(): void
    {
        $this->Account->setPlainPassword('plain-secret');

        serialize($this->Account);

        $this->assertSame('plain-secret', $this->Account->getPlainPassword());
    }

    public function testChangePasswordHash(): void
    {
        $this->Account->setNewChangePasswordHash(1_700_000_000);

        $this->assertNotNull($this->Account->getChangepwHash());
        $this->assertNotNull($this->Account->getChangepwTimelimit());

        $this->Account->removeChangePasswordHash();

        $this->assertNull($this->Account->getChangepwHash());
        $this->assertNull($this->Account->getChangepwTimelimit());
    }

    public function testNewChangePasswordHashIsValidForOneDay(): void
    {
        $this->Account->setNewChangePasswordHash(1_700_000_000);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $this->Account->getChangepwHash());
        $this->assertSame(1_700_086_400, $this->Account->getChangepwTimelimit());
    }

    public function testRenewingPasswordRecoveryReplacesTheHashAndDeadline(): void
    {
        $this->Account->setNewChangePasswordHash(1_700_000_000);
        $originalHash = $this->Account->getChangepwHash();

        $this->Account->setNewChangePasswordHash(1_700_000_060);

        $this->assertNotSame($originalHash, $this->Account->getChangepwHash());
        $this->assertSame(1_700_086_460, $this->Account->getChangepwTimelimit());
    }

    #[DataProvider('providePasswordResetExpiryCases')]
    public function testPasswordResetHashValidityAtTheGivenInstant(?string $hash, ?int $deadline, int $timestamp, bool $valid): void
    {
        $this->Account->setChangepwHash($hash);
        $this->Account->setChangepwTimelimit($deadline);

        $this->assertSame($valid, $this->Account->hasValidChangePasswordHashAt($timestamp));
    }

    /**
     * @return iterable<string, array{?string, ?int, int, bool}>
     */
    public static function providePasswordResetExpiryCases(): iterable
    {
        yield 'one second before expiry' => ['reset-hash', 1_700_086_400, 1_700_086_399, true];
        yield 'exact expiry' => ['reset-hash', 1_700_086_400, 1_700_086_400, false];
        yield 'after expiry' => ['reset-hash', 1_700_086_400, 1_700_086_401, false];
        yield 'no deadline' => ['reset-hash', null, 1_700_086_399, false];
        yield 'no hash' => [null, 1_700_086_400, 1_700_086_399, false];
        yield 'empty hash' => ['', 1_700_086_400, 1_700_086_399, false];
    }

    public function testActivationHash(): void
    {
        $this->Account->setNewActivationHash();

        $this->assertNotNull($this->Account->getActivationHash());

        $this->Account->removeActivationHash();

        $this->assertNull($this->Account->getActivationHash());
    }

    public function testNewActivationHashAndNewDeletionHashHaveThirtyTwoHexCharacters(): void
    {
        $this->Account->setNewActivationHash();
        $this->Account->setNewDeletionHash(1_700_000_000);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $this->Account->getActivationHash());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $this->Account->getDeletionHash());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function provideDeletionHashAges(): iterable
    {
        yield 'just requested' => [0, true];
        yield 'last valid second' => [86399, true];
        yield 'expired' => [86400, false];
    }

    #[DataProvider('provideDeletionHashAges')]
    public function testDeletionHashIsValidForOneDay(int $age, bool $expected): void
    {
        $this->Account->setNewDeletionHash(1_700_000_000);

        $this->assertSame($expected, $this->Account->hasValidDeletionHashAt(1_700_000_000 + $age));
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['00000000d41d8cd98f00b204e9800998'])]
    #[TestWith(['ffffffffd41d8cd98f00b204e9800998'])]
    public function testMissingAndPreviousDeletionHashesAreInvalid(?string $hash): void
    {
        $this->Account->setDeletionHash($hash);

        $this->assertFalse($this->Account->hasValidDeletionHashAt(1_700_000_000));
    }

    #[DataProvider('activationHashes')]
    public function testIsEnabledDependsOnActivationHash(?string $activationHash, bool $expectedEnabled): void
    {
        $this->Account->setActivationHash($activationHash);

        $this->assertSame($expectedEnabled, $this->Account->isEnabled());
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function activationHashes(): iterable
    {
        yield 'no hash' => [null, true];
        yield 'empty hash' => ['', true];
        yield 'hash' => ['a1b2c3', false];
        yield 'zero as text is a hash' => ['0', false];
    }

    public function testSuspensionIsIndependentFromActivationAndChangesAuthenticationState(): void
    {
        $this->Account->setSuspended(true)->setAuthenticationVersion(1);

        $this->assertTrue($this->Account->isActivated());
        $this->assertTrue($this->Account->isSuspended());
        $this->assertFalse($this->Account->isEnabled());
        $this->assertSame(1, $this->Account->getAuthenticationVersion());

        $this->Account->setSuspended(false)->setAuthenticationVersion(2);

        $this->assertTrue($this->Account->isEnabled());
        $this->assertSame(2, $this->Account->getAuthenticationVersion());
    }

    public function testAuthenticationStateSurvivesSerialization(): void
    {
        $this->Account->setSuspended(true)->setAuthenticationVersion(7);

        $restored = $this->serializeAndRestore();

        $this->assertTrue($restored->isSuspended());
        $this->assertSame(7, $restored->getAuthenticationVersion());
        $this->assertFalse($restored->isEnabled());
    }

    public function testAuthenticationVersionMakesSerializedAccountUnequal(): void
    {
        $other = clone $this->Account;
        $other->setAuthenticationVersion(1);

        $this->assertFalse($this->Account->isEqualTo($other));
    }

    /**
     * @param int<1, max> $bytes
     */
    #[DataProvider('hashLengthsInBytes')]
    public function testGetRandomHashHasTwoHexCharactersPerByte(int $bytes): void
    {
        $this->assertMatchesRegularExpression('/^[0-9a-f]{' . ($bytes * 2) . '}$/', Account::getRandomHash($bytes));
    }

    /**
     * @return iterable<string, array{int<1, max>}>
     */
    public static function hashLengthsInBytes(): iterable
    {
        yield 'one byte' => [1];
        yield 'sixteen bytes' => [16];
        yield 'thirty-two bytes' => [32];
    }

    public function testGetRandomHashUsesSixteenBytesByDefaultAndDiffersBetweenCalls(): void
    {
        $firstHash = Account::getRandomHash();

        $this->assertSame(32, strlen($firstHash));
        $this->assertNotSame($firstHash, Account::getRandomHash());
    }

    public function testGender(): void
    {
        $this->Account->setGender(Gender::Female);

        $this->assertTrue($this->Account->knowsGender());
        $this->assertTrue($this->Account->isFemale());
        $this->assertFalse($this->Account->isMale());

        $this->Account->setGender(Gender::Male);

        $this->assertTrue($this->Account->knowsGender());
        $this->assertFalse($this->Account->isFemale());
        $this->assertTrue($this->Account->isMale());
    }

    public function testGenderNoneIsNotKnown(): void
    {
        $this->Account->setGender(Gender::Female);
        $this->Account->setGender(Gender::None);

        $this->assertFalse($this->Account->knowsGender());
        $this->assertFalse($this->Account->isFemale());
        $this->assertFalse($this->Account->isMale());
    }

    public function testBirthyear(): void
    {
        $this->Account->setBirthyear(1980);

        $this->assertTrue($this->Account->knowsBirthYear());
        $this->assertSame(1980, $this->Account->getBirthyear());
    }

    public function testRemovingBirthyearMakesItUnknown(): void
    {
        $this->Account->setBirthyear(1980);
        $this->Account->setBirthyear(null);

        $this->assertFalse($this->Account->knowsBirthYear());
        $this->assertNull($this->Account->getBirthyear());
    }

    public function testSportsCollectionIsInitializedByConstructor(): void
    {
        $this->assertTrue($this->Account->getSports()->isEmpty());
    }

    public function testActivityTypesCollectionIsInitializedByConstructor(): void
    {
        $this->assertTrue($this->Account->getActivityTypes()->isEmpty());
    }

    public function testTagsEquipmentAndEquipmentTypesCollectionsAreInitializedByConstructor(): void
    {
        $this->assertTrue($this->Account->getTags()->isEmpty());
        $this->assertTrue($this->Account->getEquipment()->isEmpty());
        $this->assertTrue($this->Account->getEquipmentTypes()->isEmpty());
    }

    public function testRoleDefaultsToRoleUser(): void
    {
        $this->assertSame(['ROLE_USER'], $this->Account->getRoles());
    }

    public function testSetRoleChangesRoles(): void
    {
        $this->Account->setRole(UserRole::Admin);

        $this->assertSame(UserRole::Admin, $this->Account->getRole());
        $this->assertSame(['ROLE_ADMIN'], $this->Account->getRoles());
    }

    public function testUnknownStoredRoleIsRejected(): void
    {
        new ReflectionProperty(Account::class, 'role')->setValue($this->Account, 99);

        $this->assertNull($this->Account->getRole());
        $this->expectException(ValueError::class);

        $this->Account->getRoles();
    }

    public function testAllowSupportDefaultsToFalse(): void
    {
        $this->assertFalse($this->Account->getAllowSupport());
    }

    public function testSerializingAnAccountWithoutMailDoesNotThrow(): void
    {
        $this->Account->setUsername('no-mail-account');

        $serialized = serialize($this->Account);

        $this->assertIsString($serialized);
    }

    public function testUnserializingAnAccountThatWasSerializedWithoutMailRestoresEmptyMail(): void
    {
        $this->Account->setUsername('no-mail-account');

        $restored = $this->serializeAndRestore();

        $this->assertSame('', $restored->getMail());
    }

    public function testUnserializeWithoutDataFallsBackToDefaults(): void
    {
        $account = new Account(1_700_000_000);

        $account->__unserialize([]);

        $this->assertNull($account->getId());
        $this->assertSame('', $account->getUsername());
        $this->assertSame('', $account->getMail());
        $this->assertSame('', $account->getPassword());
        $this->assertSame('', $account->getSalt());
        $this->assertNull($account->getActivationHash());
        $this->assertSame('en', $account->getLanguage());
        $this->assertSame(['ROLE_USER'], $account->getRoles());
        $this->assertFalse($account->getAllowSupport());
        $this->assertFalse($account->isSuspended());
        $this->assertSame(0, $account->getAuthenticationVersion());
    }

    public function testUnserializedAccountHasInitializedCollections(): void
    {
        $restored = $this->serializeAndRestore();

        $this->assertTrue($restored->getSports()->isEmpty());
        $this->assertTrue($restored->getActivityTypes()->isEmpty());
        $this->assertTrue($restored->getTags()->isEmpty());
        $this->assertTrue($restored->getEquipment()->isEmpty());
        $this->assertTrue($restored->getEquipmentTypes()->isEmpty());
    }

    public function testSerializationContainsOnlyDataNeededToIdentifyAndAuthenticate(): void
    {
        $this->assertSame(
            ['id', 'username', 'mail', 'password', 'salt', 'activationHash', 'language', 'role', 'allowSupport', 'suspended', 'authenticationVersion'],
            array_keys($this->Account->__serialize())
        );
    }

    public function testSerializationDoesNotContainPlainPassword(): void
    {
        $this->Account->setPlainPassword('plain-secret-that-must-not-be-stored');

        $this->assertStringNotContainsString('plain-secret-that-must-not-be-stored', serialize($this->Account));
    }

    public function testSerializationRoundTripPreservesIdUsernameAndMail(): void
    {
        $this->Account->setUsername('round-trip-user');
        $this->Account->setMail('round-trip@example.test');

        $restored = $this->serializeAndRestore();

        $this->assertSame('round-trip-user', $restored->getUsername());
        $this->assertSame('round-trip@example.test', $restored->getMail());
    }

    public function testSerializationRoundTripPreservesPasswordAndSalt(): void
    {
        $this->Account->setPassword('some-hashed-password');
        $this->Account->setSalt('some-salt');

        $restored = $this->serializeAndRestore();

        $this->assertSame('some-hashed-password', $restored->getPassword());
        $this->assertSame('some-salt', $restored->getSalt());
    }

    public function testSerializationRoundTripPreservesActivationHash(): void
    {
        $this->Account->setActivationHash('some-activation-hash');

        $restored = $this->serializeAndRestore();

        $this->assertSame('some-activation-hash', $restored->getActivationHash());
    }

    public function testSerializationRoundTripPreservesLanguage(): void
    {
        $this->Account->setLanguage('de');

        $restored = $this->serializeAndRestore();

        $this->assertSame('de', $restored->getLanguage());
    }

    public function testSerializationRoundTripPreservesAdminRole(): void
    {
        $this->Account->setRole(UserRole::Admin);

        $restored = $this->serializeAndRestore();

        $this->assertSame(['ROLE_ADMIN'], $restored->getRoles());
    }

    public function testSerializationRoundTripPreservesAllowSupportFlag(): void
    {
        $this->Account->setAllowSupport(true);

        $restored = $this->serializeAndRestore();

        $this->assertTrue($restored->getAllowSupport());
    }

    public function testSerializationRoundTripPreservesIdAfterBeingSet(): void
    {
        $reflection = new ReflectionProperty(Account::class, 'id');
        $reflection->setValue($this->Account, 42);

        $restored = $this->serializeAndRestore();

        $this->assertSame(42, $restored->getId());
    }

    private function createAccount(
        int $id = 1,
        string $username = 'same-user',
        string $password = 'same-password',
        string $salt = 'same-salt',
        UserRole $role = UserRole::User
    ): Account {
        $account = new Account(1_700_000_000)
            ->setUsername($username)
            ->setPassword($password)
            ->setSalt($salt)
            ->setRole($role);

        new ReflectionProperty(Account::class, 'id')->setValue($account, $id);

        return $account;
    }

    public function testAccountIsEqualToAnotherAccountWithTheSameData(): void
    {
        $this->assertTrue($this->createAccount()->isEqualTo($this->createAccount()));
    }

    public function testAccountIsEqualToItself(): void
    {
        $account = $this->createAccount();

        $this->assertTrue($account->isEqualTo($account));
    }

    public function testAccountIsEqualToItsOwnSerializedAndRestoredCopy(): void
    {
        $this->Account = $this->createAccount(id: 42, role: UserRole::Admin);

        $this->assertTrue($this->Account->isEqualTo($this->serializeAndRestore()));
    }

    public function testAccountIsNotEqualWhenTheIdDiffers(): void
    {
        $this->assertFalse($this->createAccount(id: 1)->isEqualTo($this->createAccount(id: 2)));
    }

    public function testAccountIsNotEqualWhenTheUsernameDiffers(): void
    {
        $this->assertFalse($this->createAccount(username: 'user-a')->isEqualTo($this->createAccount(username: 'user-b')));
    }

    public function testAccountIsNotEqualWhenThePasswordDiffers(): void
    {
        $this->assertFalse($this->createAccount(password: 'old-hash')->isEqualTo($this->createAccount(password: 'new-hash')));
    }

    public function testAccountIsNotEqualWhenTheSaltDiffers(): void
    {
        $this->assertFalse($this->createAccount(salt: 'old-salt')->isEqualTo($this->createAccount(salt: 'new-salt')));
    }

    public function testAccountIsNotEqualWhenTheRoleDiffers(): void
    {
        $this->assertFalse(
            $this->createAccount(role: UserRole::User)->isEqualTo($this->createAccount(role: UserRole::Admin))
        );
    }

    public function testAccountIsStillEqualWhenOnlyUnrelatedDataDiffers(): void
    {
        $original = $this->createAccount();
        $changed = $this->createAccount();
        $changed->setName('Other Name')
            ->setLastAction(1700000000)
            ->setAllowMails(false);

        $this->assertTrue($original->isEqualTo($changed));
    }

    public function testAccountIsNotEqualToAnotherUserType(): void
    {
        $otherUser = $this->createStub(UserInterface::class);

        $this->assertFalse($this->createAccount()->isEqualTo($otherUser));
    }

    public function testAccountWithoutUsernameCannotBeIdentified(): void
    {
        $this->Account->setUsername('');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('An account without username cannot be identified.');

        $this->Account->getUserIdentifier();
    }

    public function testAccountWithoutStoredRoleIsARegularUser(): void
    {
        new ReflectionProperty(Account::class, 'role')->setValue($this->Account, null);

        $this->assertSame(['ROLE_USER'], $this->Account->getRoles());
    }

    public function testMissingGenderInTheDatabaseIsNotKnown(): void
    {
        new \ReflectionProperty(Account::class, 'gender')->setValue($this->Account, null);

        $this->assertFalse($this->Account->knowsGender());
        $this->assertSame(Gender::None, $this->Account->getGender());
    }

    public function testUnknownStoredTimezoneIsReplacedByUtc(): void
    {
        $this->assertSame(TimezoneIds::idOf('America/New_York'), $this->Account->setTimezone(TimezoneIds::idOf('America/New_York'))->getTimezone());
        $this->assertSame(TimezoneIds::UTC, $this->Account->setTimezone(65535)->getTimezone());
        $this->assertSame('UTC', $this->Account->getDateTimeZone()->getName());
    }
}
