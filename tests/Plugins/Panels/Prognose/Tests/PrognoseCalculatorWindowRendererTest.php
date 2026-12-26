<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Prognose\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorFormInput;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorModelFactory;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorModelHints;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorPersonalBestProvider;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorPredictionRows;
use Runalyze\Plugins\Panels\Prognose\PrognoseCalculatorWindowRenderer;
use Runalyze\Tests\Fake\FakeTranslator;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

#[Group('plugin')]
final class PrognoseCalculatorWindowRendererTest extends TestCase
{
    public function testGetRendersDefaultValuesAndDeclarativeModelControls(): void
    {
        $html = $this->renderer()->render(
            $this->account(),
            3,
            [],
            [5.0, 10.0],
            [],
            50.0,
            80,
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC),
            PaceUnit::SecondsPerKilometer
        );

        $this->assertStringContainsString('id="prognosis-calculator"', $html);
        $this->assertStringContainsString('action="/plugin/RunalyzePluginPanel_Prognose/window.php"', $html);
        $this->assertStringContainsString('value="5, 10"', $html);
        $this->assertStringContainsString('value="50"', $html);
        $this->assertStringContainsString('name="endurance" value="1" checked', $html);
        $this->assertStringContainsString('Your two best results:', $html);
        $this->assertStringContainsString('Your current effective VO2max: 50. Your current marathon shape: 80 %.', $html);
        $this->assertStringContainsString('none', $html);
        $this->assertStringContainsString('only-vo2max', $html);
        $this->assertStringContainsString('data-runalyze-prognosis-form', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('value="vo2max" selected', $html);
        $this->assertStringContainsString('hide-on-model-change only-robert-bock only-herbert-steffny only-david-cameron', $html);
    }

    public function testSubmittedBockModelPreservesFieldsAndDisplaysReferenceResults(): void
    {
        $html = $this->renderer()->render(
            $this->account(),
            3,
            [
                [
                    'distance' => 5.0,
                    's' => 1200.0,
                    'time' => 1700000000,
                ],
                [
                    'distance' => 10.0,
                    's' => 2600.0,
                    'time' => 1700001000,
                ],
            ],
            [5.0],
            [
                'model' => 'robert-bock',
                'distances' => '5',
                'best-result-km' => '5.0',
                'best-result-time' => '20:00',
                'second-best-result-km' => '10.0',
                'second-best-result-time' => '43:20',
            ],
            50.0,
            80,
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC),
            PaceUnit::SecondsPerKilometer
        );

        $this->assertStringContainsString('value="robert-bock" selected', $html);
        $this->assertStringContainsString('value="5,00"', $html);
        $this->assertStringContainsString('value="10,00"', $html);
        $this->assertStringContainsString('Your two best results:', $html);
        $this->assertStringContainsString(' and ', $html);
        $this->assertStringContainsString('20:00 <small>(', $html);
        $this->assertStringContainsString('<p class="info">The results give the constants K = 199.294875 and e = 1.115477.</p>', $html);
        $this->assertStringContainsString('only-robert-bock', $html);
        $this->assertStringContainsString('data-runalyze-prognosis-form', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testSingleTopResultDoesNotRenderSecondResultInfo(): void
    {
        $html = $this->renderer()->render(
            $this->account(),
            3,
            [[
                'distance' => 5.0,
                's' => 1200.0,
                'time' => 1700000000,
            ]],
            [5.0],
            [],
            50.0,
            80,
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC),
            PaceUnit::SecondsPerKilometer
        );

        $this->assertStringContainsString('Your two best results:', $html);
        $this->assertStringContainsString('20:00', $html);
        $this->assertStringNotContainsString(' and ', $html);
    }

    public function testImperialDefaultsConvertConfiguredDistancesToMiles(): void
    {
        $html = $this->renderer()->render(
            $this->account(),
            3,
            [],
            [5.0],
            [],
            50.0,
            80,
            new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL),
            PaceUnit::SecondsPerMile
        );

        $this->assertStringContainsString('name="distances" value="3.11"', $html);
        $this->assertStringContainsString('class="input-unit">mi</label>', $html);
    }

    private function renderer(): PrognoseCalculatorWindowRenderer
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__, 5) . '/plugins/Panels/Prognose/templates', 'Prognose');

        $twig = new Environment(new ChainLoader([
            new ArrayLoader([
                'base_logged_in.twig' => '{% block content %}{% endblock %}',
            ]),
            $loader,
        ]));
        $twig->addFilter(new TwigFilter('trans', static fn (string $value): string => $value));
        $twig->addFunction(new TwigFunction(
            'path',
            static fn (string $name): string => '/plugin/RunalyzePluginPanel_Prognose/window.php'
        ));

        $raceResults = $this->createStub(RaceresultRepository::class);
        $raceResults->method('findPersonalBestDetailsForDistances')->willReturn([]);
        $trainings = $this->createStub(TrainingRepository::class);

        return new PrognoseCalculatorWindowRenderer(new PrognoseCalculatorFormInput(), new PrognoseCalculatorModelFactory(), new PrognoseCalculatorPredictionRows(new PrognoseCalculatorPersonalBestProvider($raceResults, $trainings), new FakeTranslator()), new PrognoseCalculatorModelHints(new FakeTranslator()), $twig, new FakeTranslator());
    }

    private function account(): Account
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(12);

        return $account;
    }
}
