<?php

declare(strict_types=1);

use Runalyze\Bundle\CoreBundle\Component\Activity\SharedAthleteRequest;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Translation\LegacyTranslationScope;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\RequestStack;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class HelperDatabaseTest extends DatabaseTestCase
{
    /**
     * @throws ReflectionException
     */
    private function invokePrivateCalculationMethod(string $method): int
    {
        $reflectionMethod = new ReflectionMethod(Helper::class, $method);

        return $reflectionMethod->invoke(null);
    }

    public function testCalculateHFmaxReturnsTwoHundredWhenAccountHasNoUserData(): void
    {
        $this->assertSame(200, $this->invokePrivateCalculationMethod('calculateHFmax'));
    }

    public function testCalculateHFmaxReturnsPulseMaxOfMostRecentUserEntryWhenNotOnASharedPage(): void
    {
        $accountId = SessionAccountHandler::getId();

        $this->DB->exec('INSERT INTO `' . PREFIX . 'user` (`time`, `pulse_max`, `accountid`) VALUES (1000000000, 180, ' . $accountId . ')');
        $this->DB->exec('INSERT INTO `' . PREFIX . 'user` (`time`, `pulse_max`, `accountid`) VALUES (2000000000, 190, ' . $accountId . ')');

        $this->assertSame(190, $this->invokePrivateCalculationMethod('calculateHFmax'));
    }

    public function testHeartRatesAreReadForTheSharedAthlete(): void
    {
        $sharedAccountId = 1;
        $insert = $this->DB->prepare('INSERT INTO `' . PREFIX . 'user` (`time`, `pulse_max`, `pulse_rest`, `accountid`) VALUES (1700000000, ?, ?, ?)');
        $insert->execute([196, 54, 0]);
        $insert->execute([183, 47, $sharedAccountId]);

        $request = SymfonyRequest::create('/athlete/shared');
        $sharedAthleteRequest = new SharedAthleteRequest(new RequestStack([$request]), new LegacyTranslationScope());
        $sharedAthleteRequest->render($request, $sharedAccountId, function (): void {
            $this->assertSame(183, $this->invokePrivateCalculationMethod('calculateHFmax'));
            $this->assertSame(47, $this->invokePrivateCalculationMethod('calculateHFrest'));
        });
    }

    public function testCalculateHFrestReturnsSixtyWhenAccountHasNoUserData(): void
    {
        $this->assertSame(60, $this->invokePrivateCalculationMethod('calculateHFrest'));
    }

    public function testCalculateHFrestReturnsPulseRestOfMostRecentUserEntryWhenNotOnASharedPage(): void
    {
        $accountId = SessionAccountHandler::getId();

        $this->DB->exec('INSERT INTO `' . PREFIX . 'user` (`time`, `pulse_rest`, `accountid`) VALUES (1000000000, 55, ' . $accountId . ')');
        $this->DB->exec('INSERT INTO `' . PREFIX . 'user` (`time`, `pulse_rest`, `accountid`) VALUES (2000000000, 50, ' . $accountId . ')');

        $this->assertSame(50, $this->invokePrivateCalculationMethod('calculateHFrest'));
    }
}
