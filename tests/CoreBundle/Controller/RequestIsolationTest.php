<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Controller;

use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Account\Registration;
use Runalyze\Bundle\CoreBundle\Controller\Activity\EditController;
use Runalyze\Bundle\CoreBundle\Controller\Activity\ExportController;
use Runalyze\Bundle\CoreBundle\Controller\Activity\ViewController;
use Runalyze\Bundle\CoreBundle\Controller\CallController;
use Runalyze\Bundle\CoreBundle\Controller\Internal\Data\RaceResultsController;
use Runalyze\Bundle\CoreBundle\Controller\Internal\PanelController;
use Runalyze\Bundle\CoreBundle\Controller\My\Tools\JsonImportToolController;
use Runalyze\Bundle\CoreBundle\Controller\SharedController;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\EntityListener\ActivityListener;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Services\Dashboard\DataBrowserFactory;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Plugins\Panels\Prognose\Controller\PrognoseWindowController;
use Runalyze\Plugins\Panels\Rechenspiele\Controller\RechenspieleWindowController;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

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

    private function registerUniqueAccount(): Account
    {
        $account = new Account()
            ->setUsername('isolation_test_' . uniqid('', true))
            ->setMail('isolation_test_' . uniqid('', true) . '@example.test');

        /** @var UserPasswordHasherInterface $passwordEncoder */
        $passwordEncoder = self::getContainer()->get('security.user_password_hasher');

        $registration = new Registration($this->getEntityManager(), $passwordEncoder, new \Runalyze\Tests\Fake\FakeTranslator());
        $registration->setAccount($account);

        $account->setPassword($passwordEncoder->hashPassword($account, 'irrelevant-for-this-test'));
        $registeredAccount = $registration->registerAccount();

        return $this->getEntityManager()
            ->getRepository(Account::class)->find($registeredAccount->getId());
    }

    private function request(string $method, string $uri): void
    {
        ob_start();
        $this->Client->request($method, $uri);
        ob_end_clean();
    }

    public function testTranslatedServicesAreAvailableWithoutRegisteredTranslator(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            foreach ([
                EditController::class,
                ExportController::class,
                ViewController::class,
                CallController::class,
                RaceResultsController::class,
                PanelController::class,
                JsonImportToolController::class,
                SharedController::class,
                ActivityListener::class,
                SportRepository::class,
                DataBrowserFactory::class,
                PrognoseWindowController::class,
                RechenspieleWindowController::class,
            ] as $serviceClass) {
                $this->assertInstanceOf($serviceClass, self::getContainer()->get($serviceClass));
                $this->assertFalse(TranslatorRegistry::has());
            }
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testSearchLeavesRequestGlobalsUntouchedBeforeOpeningTheDashboardPlot(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');
        $previousGet = $_GET;
        $previousPost = $_POST;

        $this->request('GET', '/my/search?get=true&sportid[]=1&sportid[]=2');

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($previousGet, $_GET);
        $this->assertSame($previousPost, $_POST);

        $this->request('GET', '/call/window.plotSumData.php');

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
