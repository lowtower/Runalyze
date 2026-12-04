<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Configuration;
use Runalyze\Model\Factory;
use Runalyze\Tests\DatabaseTestCase;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('dependsOn')]
#[Group('dependsOnOldDatabase')]
final class PlotSumDataTest extends DatabaseTestCase
{
    public function testThePlotUsesTheSameExplicitAccountForTotalsAndDistanceMode(): void
    {
        $accountId = 1;
        $sportId = 765432;
        $year = (int) date('Y');
        $time = gmmktime(12, 0, 0, 6, 15, $year);
        $this->DB->prepare('INSERT INTO `' . PREFIX . 'sport` (`id`, `accountid`, `name`, `distances`) VALUES (?, ?, ?, 1)')
            ->execute([$sportId, $accountId, 'Test sport']);
        $insert = $this->DB->prepare('INSERT INTO `' . PREFIX . 'training` (`accountid`, `sportid`, `time`, `s`, `distance`) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$accountId, $sportId, $time, 3600, 17.5]);
        $insert->execute([0, $sportId, $time, 7200, 0]);

        $account = new ReflectionProperty(PDOforRunalyze::class, 'accountID');
        $previousAccountId = $account->getValue($this->DB);
        $distanceUnits = Configuration::General()->distanceUnitSystem();
        $previousUnits = $distanceUnits->valueAsString();
        unset(Factory::$StaticCache['sport']);

        try {
            $this->DB->setAccountID(0);
            $distanceUnits->setFromString('metric');
            $query = new InputBag([
                'y' => (string) $year,
                'sportid' => (string) $sportId,
            ]);

            $plot = new PlotMonthSumData($accountId, $query, '/plot', 'month');

            $this->assertMatchesRegularExpression('/\[5,"?17\.50*"?\]/', $plot->getJavaScript());

            $insert->execute([$accountId, $sportId, $time, 3600, 0]);

            $plot = new PlotMonthSumData($accountId, $query, '/plot', 'month');

            $this->assertMatchesRegularExpression('/\[5,"?2(?:\.0+)?"?\]/', $plot->getJavaScript());
        } finally {
            $distanceUnits->setFromString($previousUnits);
            $account->setValue($this->DB, $previousAccountId);
            unset(Factory::$StaticCache['sport']);
        }
    }
}
