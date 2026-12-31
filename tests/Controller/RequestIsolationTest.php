<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\Activity\EditController;
use App\Controller\Activity\ExportController;
use App\Controller\Activity\ViewController;
use App\Controller\DashboardController;
use App\Controller\Internal\Data\RaceResultsController;
use App\Controller\Internal\PanelController;
use App\Controller\Settings\GeneralSettingsController;
use App\Controller\Settings\PluginController;
use App\Controller\SharedController;
use App\Controller\Tools\JsonImportToolController;
use App\Entity\Account;
use App\EntityListener\ActivityListener;
use App\Repository\SportRepository;
use App\Services\Dashboard\DataBrowserFactory;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Plugins\Panels\Prognose\Controller\PrognoseController;
use Runalyze\Plugins\Panels\Rechenspiele\Controller\RechenspieleController;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class RequestIsolationTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function request(string $method, string $uri): void
    {
        ob_start();
        $this->Client->request($method, $uri);
        ob_end_clean();
    }

    public function testTranslatedServicesAreAvailable(): void
    {
        foreach ([
            EditController::class,
            ExportController::class,
            ViewController::class,
            DashboardController::class,
            GeneralSettingsController::class,
            PluginController::class,
            RaceResultsController::class,
            PanelController::class,
            JsonImportToolController::class,
            SharedController::class,
            ActivityListener::class,
            SportRepository::class,
            DataBrowserFactory::class,
            PrognoseController::class,
            RechenspieleController::class,
        ] as $serviceClass) {
            $this->assertInstanceOf($serviceClass, self::getContainer()->get($serviceClass));
        }
    }

    public function testSearchLeavesRequestGlobalsUntouchedBeforeOpeningTheDashboardPlot(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $previousGet = $_GET;
        $previousPost = $_POST;

        $this->request('GET', '/search?get=true&sportid[]=1&sportid[]=2');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($previousGet, $_GET);
        $this->assertSame($previousPost, $_POST);

        $this->request('GET', '/activity-sum');

        $this->assertStatusCode(200, $this->Client);
    }

    public function testSharedAthletePlotIgnoresUnrelatedPostData(): void
    {
        $previousPost = $_POST;
        try {
            $_POST['sportid'] = ['1', '2'];

            $this->request('GET', '/athlete/' . $this->Account->getUsername() . '?type=month');
            $this->assertStatusCode(200, $this->Client);
        } finally {
            $_POST = $previousPost;
        }
    }
}
