<?php

declare(strict_types=1);

namespace App\Tests\Controller\Activity;

use App\Component\Activity\Laps\LapIntensity;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\Weather\WeatherSource;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Entity\Equipment;
use App\Entity\EquipmentType;
use App\Entity\Raceresult;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Repository\TrainingRepository;
use App\Services\Activity\DataSeriesRemover;
use App\Services\ElevationCorrection\Exception\InvalidResponseException;
use App\Services\ElevationCorrection\Exception\NoResponseException;
use App\Services\ElevationCorrection\Exception\OverQueryLimitException;
use App\Services\ElevationCorrection\Strategy\Geonames;
use App\Services\ElevationCorrection\Strategy\TerrainTiles;
use App\Services\Import\ElevationCorrection;
use App\Services\RouteNameEvaluation\RouteNameEval;
use App\Services\RouteNameEvaluation\RouteNameEvalResult;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Throwable;

/**
 * These tests exercise EditController through real HTTP requests against the actual routes.
 *
 * The elevation correction tests are limited to branches that do not perform any real HTTP call
 * to an external elevation provider (Geonames): the "no route present" case and the
 * "strategy=none" (remove corrected elevation) case.
 */
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class EditControllerTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->registerUniqueAccount();
    }

    private function getTrainingRepository(): TrainingRepository
    {
        return $this->getEntityManager()
            ->getRepository(Training::class);
    }

    private function createTrainingForAccount(Account $account, int $time, bool $withRoute = false): Training
    {
        // Training::$s defaults to 0.0, but is constrained by Assert\GreaterThan(0). Any test
        // that submits the ActivityType edit form (even unmodified, pre-filled values obtained
        // via the DomCrawler) would otherwise fail validation on this field regardless of what
        // else is being tested, causing the controller to re-render the form as invalid instead
        // of persisting the submission.
        $activity = new Training()
            ->setAccount($account)
            ->setSport($this->findSportOf($account, InternalSport::Running))
            ->setTime($time)
            ->setS(1800.0);

        if ($withRoute) {
            $activity->setRoute(new Route());
        }

        $this->getTrainingRepository()
            ->save($activity);

        return $activity;
    }

    /**
     * Removes the "splits" CollectionType prototype markup (the ".split-prototype" container in
     * activity/form.html.twig) from the crawled DOM before building the Form object.
     *
     * That container is only hidden via a CSS class ("hide"), not via a "hidden" input type or
     * a "disabled" attribute, so its inputs (named "activity[splits][__name__][distance]" etc.,
     * using Symfony's default CollectionType prototype_name "__name__") are regular, active form
     * fields as far as DomCrawler is concerned. In a real browser, client-side JavaScript is
     * responsible for never submitting this template (it only clones and activates it when the
     * user clicks "add new lap"); this test has no JavaScript engine, so without this removal
     * the crawler would submit the empty prototype as if it were a real split, and
     * ActivityRoundType::reverseTransform() would then construct a Round with a null distance,
     * causing a TypeError. This mirrors real browser behaviour rather than working around a
     * production defect.
     */
    private function removeSplitsPrototypeFromForm(Crawler $formCrawler): void
    {
        $formNode = $formCrawler->getNode(0);

        foreach (new Crawler($formNode)->filter('.split-prototype') as $prototypeNode) {
            $prototypeNode->parentNode?->removeChild($prototypeNode);
        }
    }

    /**
     * Toggles the "is_race" checkbox on an already-crawled ActivityType edit form using the
     * DomCrawler's dedicated checkbox API (tick()/untick()), rather than guessing the submitted
     * string value ('1' vs. 'on' vs. empty). The field must be addressed by its full rendered
     * HTML name ("activity[is_race]"), not the short form-relative name ("is_race") - the latter
     * only works with Client::submitForm(), not with the lower-level Form::set()/ArrayAccess API
     * used by Client::submit(), which resolves names by their exact bracket-notation path.
     */
    private function setIsRaceCheckbox(Form $form, bool $isRace): void
    {
        /** @var ChoiceFormField $isRaceField */
        $isRaceField = $form->get('activity[is_race]');

        if ($isRace) {
            $isRaceField->tick();
        } else {
            $isRaceField->untick();
        }
    }

    /**
     * Crawls the edit form for $activity and returns a submittable Form object, with the
     * "splits" collection prototype already stripped out (see removeSplitsPrototypeFromForm()).
     */
    private function crawlActivityEditForm(int $activityId): Form
    {
        $crawler = $this->Client->request('GET', '/activity/' . $activityId . '/edit');
        $this->assertStatusCode(200, $this->Client);

        $formCrawler = $crawler->filter('form[name=activity]');
        $this->removeSplitsPrototypeFromForm($formCrawler);

        return $formCrawler->form();
    }

    public function testActivityEditActionRequiresAuthentication(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');

        $this->isSuccessful($this->Client->getResponse(), false);
    }

    public function testActivityEditActionReturns404ForAnUnknownId(): void
    {
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/999999999/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testActivityEditActionReturns404ForAnActivityBelongingToAnotherAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, time());

        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');

        $this->assertStatusCode(404, $this->Client);
    }

    public function testActivityEditActionRendersTheActivityForm(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()
            ->getContent();
        $this->assertStringContainsString('id="activity"', $content);
        $this->assertStringContainsString('data-activity-form-is-new="false"', $content);
        $this->assertStringContainsString('data-activity-form="true"', $content);
        $this->assertStringContainsString('data-activity-form-save-label="', $content);
        $this->assertStringNotContainsString('Runalyze.initializeActivityForm()', $content);
    }

    #[TestWith([WeatherSource::OpenWeatherMap, 'https://openweathermap.org/'])]
    #[TestWith([WeatherSource::MeteostatNet, 'https://meteostat.net/'])]
    #[TestWith([WeatherSource::OpenMeteo, 'https://open-meteo.com/'])]
    public function testWeatherAttributionIsRenderedForStoredProvider(WeatherSource $source, string $url): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $activity->setTemperature(12)->setWeatherSource($source->value);
        $this->getTrainingRepository()->save($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $crawler = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');
        $this->assertStatusCode(200, $this->Client);
        $this->assertSame((string) $source->value, $crawler->filter('#activity_weatherSource')->attr('value'));
        $this->assertSame($url, $crawler->filter('.weatherdata-source a')->first()->attr('href'));
        $this->assertStringContainsString('Source of weather data:', $crawler->filter('.weatherdata-source')->text());
    }

    #[\PHPUnit\Framework\Attributes\TestWith([EquipmentType::CHOICE_SINGLE])]
    #[\PHPUnit\Framework\Attributes\TestWith([EquipmentType::CHOICE_MULTIPLE])]
    public function testActivityFormEscapesEquipmentNames(int $input): void
    {
        $categoryName = '<img class="injected" src="category">';
        $equipmentName = '<img class="injected" src="equipment">';
        $em = $this->getEntityManager();
        $category = new EquipmentType()
            ->setAccount($this->Account)
            ->setName($categoryName)
            ->setInput($input);
        $em->persist($category);
        $em->persist(new Equipment()->setAccount($this->Account)->setType($category)->setName($equipmentName));
        $em->flush();
        $activity = $this->createTrainingForAccount($this->Account, time());
        $em->refresh($this->Account);
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit')->filter('form#activity');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $form->filter('img.injected'));
        $this->assertStringContainsString($categoryName, $form->text());
        $this->assertStringContainsString($equipmentName, $form->text());
    }

    /**
     * Regression test for the fix in TrainingRepository::ensureThatSportAndTypeAreManaged() being
     * called explicitly and early in EditController::activityEditAction(). SportChoiceType
     * resolves the submitted "sport" choice into a Sport entity that is not guaranteed to be the
     * exact object instance the current EntityManager's unit of work already tracks for that row
     * - this happens on EVERY submission of this form, regardless of what else changes. Before
     * the fix, saving such an activity failed with "A new entity was found through the
     * relationship 'Training#sport' that was not configured to cascade persist operations",
     * turning every edit of an existing activity into a 500 error.
     */
    public function testActivityEditActionSuccessfullyUpdatesAnActivityWithoutCrashingOnTheSportAssociation(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $form['activity[title]'] = 'Updated via regression test';
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertSame('Updated via regression test', $reloadedActivity->getTitle());
        $this->assertSame('Running', $reloadedActivity->getSport()->getName());
    }

    #[TestWith(['10:20:37', '10:20:37'])]
    #[TestWith(['10:20', '10:20:00'])]
    public function testActivityEditActionSavesTheSecondsOfTheStartTime(string $submitted, string $expected): void
    {
        $activity = $this->createTrainingForAccount($this->Account, strtotime('2025-06-15 10:20:37 UTC'));
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $this->assertSame('10:20:37', $form->getValues()['activity[time][time]']);
        $form['activity[time][time]'] = $submitted;
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $reloaded = $this->getTrainingRepository()->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloaded);
        $this->assertSame('2025-06-15 ' . $expected, gmdate('Y-m-d H:i:s', $reloaded->getTime()));
    }

    public function testActivityEditActionSavesALapWithoutDistance(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $values = $form->getPhpValues();
        $values['activity']['splits'] = [[
            'distance' => '',
            'duration' => '1:30',
            'intensity' => LapIntensity::Rest->value,
        ]];
        $this->Client->request('POST', $form->getUri(), $values);

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()->clear();
        $laps = $this->getTrainingRepository()->find($activity->getId())?->getSplits();
        $this->assertInstanceOf(RoundCollection::class, $laps);
        $this->assertCount(1, $laps);
        $this->assertSame(0.0, $laps[0]->getDistance());
        $this->assertSame(90.0, $laps[0]->getDuration());
    }

    public function testActivityEditActionSavesChangesAndRedirectsToNextMultiEditorActivity(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time() - 3600);
        $next = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $form['activity[title]'] = 'Saved before continuing';
        $form['activity[next-multi-editor]'] = (string) $next->getId();
        $this->Client->submit($form);

        $this->assertStatusCode(302, $this->Client);
        $this->assertSame('/activity/' . $next->getId() . '/edit?multi=1', $this->Client->getResponse()->headers->get('Location'));

        $this->getEntityManager()->clear();
        $reloaded = $this->getTrainingRepository()->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloaded);
        $this->assertSame('Saved before continuing', $reloaded->getTitle());
    }

    public function testActivityEditActionCreatesARaceresultWhenIsRaceIsSubmitted(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $this->setIsRaceCheckbox($form, isRace: true);
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertTrue($reloadedActivity->hasRaceresult());
    }

    public function testActivityEditActionRemovesTheRaceresultWhenIsRaceIsUnchecked(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $activity->setRaceresult(new Raceresult()->fillFromActivity($activity));
        $this->getTrainingRepository()
            ->save($activity);
        $this->assertTrue($activity->hasRaceresult());

        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $this->setIsRaceCheckbox($form, isRace: false);
        $this->Client->submit($form);

        $this->assertStatusCode(200, $this->Client);

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertFalse($reloadedActivity->hasRaceresult());
    }

    public function testMultiEditorActionRendersNavigationForGivenActivityIds(): void
    {
        $first = $this->createTrainingForAccount($this->Account, time() - 3600);
        $second = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/multi-editor?ids=' . $first->getId() . ',' . $second->getId());

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()
            ->getContent();
        $this->assertStringContainsString('data-activity="' . $first->getId() . '"', $content);
        $this->assertStringContainsString('data-activity="' . $second->getId() . '"', $content);
        $this->assertStringContainsString('data-multi-editor="true"', $content);
        $this->assertCount(1, $this->Client->getCrawler()->filter('#main #multi-editor-form'));
        $this->assertCount(1, $this->Client->getCrawler()->filter('#main #multi-editor-navigation'));
        $this->assertCount(1, $this->Client->getCrawler()->filter('#panels'));
        $this->assertStringContainsString('data-multi-editor-continue-label="', $content);
        $this->assertStringContainsString('data-edit-url="/activity/' . $first->getId() . '/edit"', $content);
        $this->assertStringContainsString('data-edit-url="/activity/' . $second->getId() . '/edit"', $content);
        $this->assertStringNotContainsString('Runalyze.Overlay.load', $content);
    }

    public function testMultiEditorFragmentKeepsTheMultiModeWhenSaving(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->xmlHttpRequest('GET', '/activity/' . $activity->getId() . '/edit?multi=1');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('form#activity.ajax'));
        $this->assertSame('/activity/' . $activity->getId() . '/edit?multi=1', $page->filter('form#activity')->attr('action'));
        $this->assertCount(0, $page->filter('#main'));
    }

    public function testMultiEditorActionExcludesActivitiesBelongingToAnotherAccount(): void
    {
        $own = $this->createTrainingForAccount($this->Account, time());
        $foreign = $this->createTrainingForAccount($this->getDefaultAccount(), time() - 3600);
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/activity/multi-editor?ids=' . $own->getId() . ',' . $foreign->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(1, $page->filter('.multi-edit-list > [data-activity]'));
        $this->assertSame((string) $own->getId(), $page->filter('.multi-edit-list > [data-activity]')->attr('data-activity'));
    }

    /**
     * Regression test for the fix in TrainingRepository::getPartialEntitiesForPreview(), which
     * previously omitted "sport" from its partial select. Since ActivityDecorator::getTitle() -
     * called unconditionally by ActivityPreview for every result - unconditionally reads
     * Training::getSport() in nearly every branch, and Training::$sport is a non-nullable typed
     * property without a default value, every activity returned by this query used to trigger a
     * fatal "must not be accessed before initialization" error as soon as the multi-editor
     * navigation was rendered with at least one real, persisted activity.
     */
    public function testMultiEditorActionDoesNotCrashAndRendersTheSportIconForRealActivities(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/multi-editor?ids=' . $activity->getId());

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('icons8-Running', (string) $this->Client->getResponse()->getContent());
    }

    public function testMultiEditorActionWithoutIdsFallsBackToTheLatestActivitiesForTheAccount(): void
    {
        $this->createTrainingForAccount($this->Account, time());
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', '/activity/multi-editor');

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('icons8-Running', (string) $this->Client->getResponse()->getContent());
    }

    private function activityDeleteToken(): string
    {
        $crawler = $this->Client->request('GET', '/settings/account');
        $this->assertStatusCode(200, $this->Client);
        $token = $crawler->filter('meta[name="runalyze-activity-delete-token"]')->attr('content');
        $this->assertNotNull($token);
        $this->assertNotSame('', $token);

        return $token;
    }

    public function testDeleteActionRemovesTheActivityAndRedirects(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $activityId = $this->idOf($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $token = $this->activityDeleteToken();
        $this->Client->request('POST', '/activity/' . $activityId . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(302, $this->Client);

        $this->getEntityManager()
            ->clear();
        $this->assertNull($this->getTrainingRepository()->find($activityId));
    }

    public function testDeleteActionReturns404ForAnActivityBelongingToAnotherAccount(): void
    {
        $otherAccount = $this->registerUniqueAccount();
        $activity = $this->createTrainingForAccount($otherAccount, time());

        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->activityDeleteToken();
        $this->Client->request('POST', '/activity/' . $activity->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertStatusCode(404, $this->Client);
    }

    private function elevationCorrectionToken(): string
    {
        $account = $this->findExisting(Account::class, $this->idOf($this->Account));
        $activity = $this->createTrainingForAccount($account, time(), withRoute: true);
        $activity->getRoute()?->setGeohashes(['u1xjhxf507s1', 'u1xjhxf6b7s9']);
        $this->getTrainingRepository()
            ->save($activity);

        $crawler = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');
        $this->assertStatusCode(200, $this->Client);
        $button = $crawler->filter('button[data-runalyze-post-url$="/activity/' . $activity->getId() . '/elevation-correction"]');
        $this->assertSame('gps-results', $button->attr('data-target'));

        return (string) $button->attr('data-csrf-token');
    }

    public function testElevationCorrectionActionRejectsGetRequestsAndInvalidTokens(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time(), withRoute: true);
        $activity->getRoute()?->setElevationsCorrected([100, 120]);
        $this->getTrainingRepository()
            ->save($activity);
        $url = '/activity/' . $activity->getId() . '/elevation-correction?strategy=none';
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('GET', $url);
        $this->assertStatusCode(405, $this->Client);
        $this->Client->request('POST', $url);
        $this->assertStatusCode(403, $this->Client);
        $this->Client->request('POST', $url, [
            '_token' => 'invalid',
        ]);
        $this->assertStatusCode(403, $this->Client);

        $this->getEntityManager()
            ->clear();
        $this->assertTrue($this->getTrainingRepository()->find($activity->getId())?->getRoute()?->hasCorrectedElevations());
    }

    public function testElevationCorrectionActionReturns404ForAnActivityBelongingToAnotherAccount(): void
    {
        $activity = $this->createTrainingForAccount($this->registerUniqueAccount(), time(), withRoute: true);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction?strategy=none', [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(404, $this->Client);
    }

    public function testElevationCorrectionActionShowsAnErrorWhenTheActivityHasNoRoute(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time(), withRoute: false);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction', [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringNotContainsString('data-runalyze-command="refresh-activity-overlay"', $content);
        $this->assertStringNotContainsString('Runalyze.Overlay.load', $content);
    }

    public function testElevationCorrectionActionWithStrategyNoneRemovesCorrectedElevationWithoutContactingAnExternalProvider(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time(), withRoute: true);
        $activity->getRoute()?->setElevationsCorrected([100, 120]);
        $this->getTrainingRepository()
            ->save($activity);
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction?strategy=none', [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $content = (string) $this->Client->getResponse()->getContent();
        $this->assertStringContainsString('data-runalyze-command="refresh-activity-overlay"', $content);
        $this->assertStringContainsString('data-runalyze-edit-url="http://localhost/activity/' . $activity->getId() . '/edit"', $content);
        $this->assertStringContainsString('data-runalyze-elevation-url="http://localhost/activity/' . $activity->getId() . '/elevation-info"', $content);
        $this->assertStringNotContainsString('Runalyze.Overlay.load', $content);

        $this->getEntityManager()
            ->clear();
        $reloadedActivity = $this->getTrainingRepository()
            ->find($activity->getId());
        $this->assertInstanceOf(Training::class, $reloadedActivity);
        $this->assertFalse($reloadedActivity->getRoute()?->hasCorrectedElevations());
    }

    public function testRemovingTheGpsPathAlsoRemovesItsBoundaries(): void
    {
        $activity = $this->createTrainingForAccount($this->Account, time());
        $activity->setRoute(new Route()
            ->setGeohashes(['u1xjhxf507s1', 'u1xjhxf6b7s9'])
            ->setElevationsOriginal([100, 120]));
        $activity->setTrackdata(new Trackdata()
            ->setTime([10, 20])
            ->setHeartrate([120, 130]));
        $this->getTrainingRepository()->save($activity);
        $this->assertNotNull($activity->getRoute()?->getStartpoint());
        $this->loginClient($this->Client, $this->Account, 'default');

        $form = $this->crawlActivityEditForm($this->idOf($activity));
        $values = $form->getPhpValues();
        $values['activity']['data_series_remover'] = [DataSeriesRemover::KEY_ROUTE_GEOHASHES, DataSeriesRemover::KEY_TRACKDATA_HEART_RATE];
        $this->Client->request('POST', $form->getUri(), $values);

        $this->assertStatusCode(200, $this->Client);
        $reloaded = $this->findFresh(Training::class, $this->idOf($activity));
        $this->assertInstanceOf(Training::class, $reloaded);
        $this->assertNull($reloaded->getTrackdata()?->getHeartrate());
        $this->assertSame([10, 20], $reloaded->getTrackdata()?->getTime());
        $route = $reloaded->getRoute();
        $this->assertInstanceOf(Route::class, $route);
        $this->assertSame([100, 120], $route->getElevationsOriginal());
        $this->assertNull($route->getGeohashes());
        $this->assertNull($route->getStartpoint());
        $this->assertNull($route->getEndpoint());
        $this->assertNull($route->getMin());
        $this->assertNull($route->getMax());
    }

    /**
     * @param class-string<TerrainTiles|Geonames> $strategyClass
     */
    #[DataProvider('elevationSources')]
    public function testElevationIsCorrectedWithTheSelectedSource(string $name, string $strategyClass): void
    {
        $strategy = $this->createStub($strategyClass);
        $strategy->method('loadAltitudeData')->willReturn([100, 150]);
        self::getContainer()->set($strategyClass, $strategy);
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction?strategy=' . $name, [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertStringContainsString('Elevation data has been corrected.', (string) $this->Client->getResponse()->getContent());
        $reloaded = $this->findFresh(Training::class, $this->idOf($activity));
        $this->assertSame([100, 150], $reloaded?->getRoute()?->getElevationsCorrected());
        $this->assertSame(50, $reloaded->getElevation());
    }

    /**
     * @return iterable<string, array{string, class-string<TerrainTiles|Geonames>}>
     */
    public static function elevationSources(): iterable
    {
        yield 'Terrain Tiles' => ['TerrainTiles', TerrainTiles::class];
        yield 'Geonames' => ['Geonames', Geonames::class];
    }

    /**
     * @param class-string<Throwable>|null $exceptionClass
     */
    #[DataProvider('elevationFailures')]
    public function testFailedElevationCorrectionExplainsTheReasonOfEachSource(?string $exceptionClass, string $expectedReason): void
    {
        $correction = $this->createStub(ElevationCorrection::class);
        $correction->method('getLastAttemptReasons')->willReturn([
            TerrainTiles::class => 'no_data',
            Geonames::class => 'no_data',
        ]);
        $correction->method('getLastAttemptExceptions')->willReturn($exceptionClass === null ? [] : [
            Geonames::class => $exceptionClass,
        ]);
        self::getContainer()->set(ElevationCorrection::class, $correction);
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction', [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame([
            'Terrain Tiles: no data available for this location',
            'Geonames: ' . $expectedReason,
        ], $page->filter('.flash-messages li')->each(static fn (Crawler $reason): string => $reason->text()));
        $this->assertFalse($this->findFresh(Training::class, $this->idOf($activity))?->getRoute()?->hasCorrectedElevations());
    }

    /**
     * @return iterable<string, array{class-string<Throwable>|null, string}>
     */
    public static function elevationFailures(): iterable
    {
        yield 'no exception' => [null, 'no data available for this location'];
        yield 'query limit' => [OverQueryLimitException::class, 'query limit exceeded'];
        yield 'network error' => [NoResponseException::class, 'no response received (network error)'];
        yield 'rejected request' => [InvalidResponseException::class, 'request was rejected (check API configuration/credentials)'];
        yield 'other exception' => [RuntimeException::class, 'no data available for this location'];
    }

    public function testFailedElevationCorrectionWithoutReasonsShowsTheGeneralMessage(): void
    {
        $correction = $this->createStub(ElevationCorrection::class);
        $correction->method('getLastAttemptReasons')->willReturn([]);
        self::getContainer()->set(ElevationCorrection::class, $correction);
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('POST', '/activity/' . $activity->getId() . '/elevation-correction', [
            '_token' => $this->elevationCorrectionToken(),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame('Elevation data could not be retrieved.', $page->filter('.flash-messages [role="alert"]')->text());
    }

    /**
     * @param array<string, string> $expectedResponse
     */
    #[DataProvider('routeNameResults')]
    public function testRouteNameIsReturnedForTheFormButNotSaved(RouteNameEvalResult|Throwable|null $result, array $expectedResponse): void
    {
        $evaluation = $this->createStub(RouteNameEval::class);
        $evaluation->method('isPossible')
            ->willReturn(true);
        $result instanceof Throwable
            ? $evaluation->method('evaluate')->willThrowException($result)
            : $evaluation->method('evaluate')->willReturn($result);
        self::getContainer()->set(RouteNameEval::class, $evaluation);
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->disableReboot();
        $button = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit')
            ->filter('button.route-name-load');

        $this->Client->request('POST', (string) $button->attr('data-url'), [
            '_token' => $button->attr('data-csrf-token'),
            'notes' => 'My note',
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($expectedResponse, json_decode((string) $this->Client->getResponse()->getContent(), true));
        $this->assertNull($this->findFresh(Training::class, $this->idOf($activity))?->getRouteName());
    }

    /**
     * @return iterable<string, array{RouteNameEvalResult|Throwable|null, array<string, string>}>
     */
    public static function routeNameResults(): iterable
    {
        yield 'name found' => [new RouteNameEvalResult('Garmisch - Kramerspitz', 'Verpflegung: Hut'), [
            'routeName' => 'Garmisch - Kramerspitz',
            'notes' => "My note\n\nStrecken-Info>>\nVerpflegung: Hut\n<<Strecken-Info",
            'message' => 'The route name has been filled in. It is saved together with the form.',
        ]];
        yield 'no name found' => [null, [
            'message' => 'No route name has been found.',
        ]];
        yield 'provider not available' => [new RuntimeException('Overpass is not available'), [
            'message' => 'The route name could not be retrieved. Please try again later.',
        ]];
    }

    public function testRouteNameIsNotRequestedForAnActivityWithoutGpsData(): void
    {
        $evaluation = $this->createMock(RouteNameEval::class);
        $evaluation->method('isPossible')
            ->willReturn(true);
        $evaluation->expects($this->never())
            ->method('evaluate');
        self::getContainer()->set(RouteNameEval::class, $evaluation);
        $activity = $this->createTrainingForAccount($this->Account, time());
        $activityWithGpsPath = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');
        $this->Client->disableReboot();
        $button = $this->Client->request('GET', '/activity/' . $activityWithGpsPath->getId() . '/edit')
            ->filter('button.route-name-load');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/route-name', [
            '_token' => $button->attr('data-csrf-token'),
        ]);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame([
            'message' => 'No route name has been found.',
        ], json_decode((string) $this->Client->getResponse()->getContent(), true));
    }

    public function testRouteNameButtonIsHiddenWithoutAConfiguredProvider(): void
    {
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');

        $page = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit');

        $this->assertStatusCode(200, $this->Client);
        $this->assertCount(0, $page->filter('button.route-name-load'));
    }

    public function testRouteNameIsNotReturnedWithInvalidTokenOrForUnknownAndForeignActivities(): void
    {
        $evaluation = $this->createStub(RouteNameEval::class);
        $evaluation->method('isPossible')
            ->willReturn(true);
        self::getContainer()->set(RouteNameEval::class, $evaluation);
        $foreignActivity = $this->createTrainingForAccount($this->registerUniqueAccount(), time());
        $activity = $this->createTrainingWithGpsPath();
        $this->loginClient($this->Client, $this->Account, 'default');
        $token = $this->Client->request('GET', '/activity/' . $activity->getId() . '/edit')
            ->filter('button.route-name-load')
            ->attr('data-csrf-token');

        $this->Client->request('POST', '/activity/' . $activity->getId() . '/route-name');
        $this->assertStatusCode(403, $this->Client);

        foreach ([$this->idOf($foreignActivity), 999999999] as $id) {
            $this->Client->request('POST', '/activity/' . $id . '/route-name', [
                '_token' => $token,
            ]);
            $this->assertStatusCode(404, $this->Client);
        }
    }

    private function createTrainingWithGpsPath(): Training
    {
        $activity = $this->createTrainingForAccount($this->findExisting(Account::class, $this->idOf($this->Account)), time());
        $activity->setRoute(new Route()->setGeohashes(['u1xjhxf507s1', 'u1xjhxf6b7s9']));
        $this->getTrainingRepository()->save($activity);

        return $activity;
    }
}
