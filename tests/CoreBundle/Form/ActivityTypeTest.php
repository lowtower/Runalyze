<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Condition;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Tag;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Form\ActivityType;
use Runalyze\Bundle\CoreBundle\Form\Type\RpeType;
use Runalyze\Bundle\CoreBundle\Form\Type\WeatherConditionType;
use Runalyze\Bundle\CoreBundle\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresClient')]
final class ActivityTypeTest extends AbstractFixturesAwareWebTestCase
{
    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->Account = $this->getDefaultAccount();
        $this->loginClient($this->Client, $this->Account, 'default');
    }

    private function persistTag(string $name, ?Account $account = null): Tag
    {
        $tag = new Tag()
            ->setAccount($account ?? $this->Account)
            ->setTag($name);

        $this->getEntityManager()
            ->persist($tag);
        $this->getEntityManager()
            ->flush();
        $this->getEntityManager()
            ->refresh($tag);

        return $tag;
    }

    private function createTransientActivity(): Training
    {
        return new Training()
            ->setAccount($this->Account)
            ->setSport($this->getDefaultAccountsRunningSport())
            ->setTime(1700000000);
    }

    /**
     * @return FormInterface<Training>
     */
    private function createActivityForm(Training $activity): FormInterface
    {
        return self::getContainer()->get('form.factory')->create(ActivityType::class, $activity);
    }

    public function testTranslatedChoiceTypes(): void
    {
        $factory = self::getContainer()->get('form.factory');
        $this->assertInstanceOf(FormFactoryInterface::class, $factory);
        $translator = self::getContainer()->get('translator.default');
        $this->assertInstanceOf(TranslatorInterface::class, $translator);

        $rpe = $factory->create(RpeType::class);
        $this->assertSame(
            [
                1 => '1 - Very light',
                2 => '2 - Light',
                3 => '3 - Moderate',
                4 => '4 - Somewhat hard',
                5 => '5 - Hard',
                6 => '6 - Hard',
                7 => '7 - Very Hard',
                8 => '8 - Very Hard',
                9 => '9 - Extremely hard',
                10 => '10 - Maximal exertion',
            ],
            array_column($rpe->createView()->vars['choices'], 'label', 'data')
        );
        $rpe->submit('5');
        $this->assertTrue($rpe->isSynchronized());
        $this->assertSame(5, $rpe->getData());

        $weather = $factory->create(WeatherConditionType::class);
        $labels = [];
        foreach (Condition::completeList() as $id) {
            $labels[$id] = new Condition($id, $translator)->string();
        }

        $this->assertSame(
            $labels,
            array_column($weather->createView()->vars['choices'], 'label', 'data')
        );
        $weather->submit((string) WeatherConditionProfile::SUNNY);
        $this->assertTrue($weather->isSynchronized());
        $this->assertSame(WeatherConditionProfile::SUNNY, $weather->getData());
    }

    public function testSelectingAPreviouslyUnassignedExistingTagAttachesIt(): void
    {
        $existingTag = $this->persistTag('existing-tag');
        $activity = $this->createTransientActivity();
        $form = $this->createActivityForm($activity);

        $this->assertCount(0, $activity->getTag(), 'Test assumes the activity starts with no tags assigned.');

        $form->submit([
            'tag' => [(string) $existingTag->getId()],
        ], false);

        $this->assertTrue($form->isSubmitted());
        $this->assertCount(1, $activity->getTag());
        $this->assertTrue($activity->getTag()->contains($existingTag));
    }

    public function testTagOfAnotherAccountCannotBeAttached(): void
    {
        $foreignTag = $this->persistTag('foreign-tag', $this->getEmptyAccount());
        $activity = $this->createTransientActivity();
        $form = $this->createActivityForm($activity);

        $form->submit([
            'tag' => [(string) $foreignTag->getId()],
        ], false);

        $this->assertCount(0, $activity->getTag());
        $this->assertStringNotContainsString('foreign-tag', serialize($form->createView()->children['tag']->vars['choices']));
    }

    public function testDeselectingAPreviouslyAssignedExistingTagRemovesIt(): void
    {
        $existingTag = $this->persistTag('to-be-removed');
        $activity = $this->createTransientActivity();
        $activity->addTag($existingTag);

        $form = $this->createActivityForm($activity);
        $this->assertCount(1, $activity->getTag(), 'Test assumes the activity starts with exactly the one pre-assigned tag.');

        $form->submit([
            'tag' => [],
        ], false);

        $this->assertCount(0, $activity->getTag());
    }

    public function testEnteringABrandNewTagNameCreatesAndAttachesIt(): void
    {
        $activity = $this->createTransientActivity();
        $form = $this->createActivityForm($activity);

        $form->submit([
            'tag' => ['completely-new-tag-name'],
        ], false);

        $newTags = $this->getEntityManager()
            ->getRepository(Tag::class)->findBy([
                'account' => $this->Account->getId(),
                'tag' => 'completely-new-tag-name',
            ]);
        $this->assertCount(1, $newTags, 'The new tag must have been persisted exactly once.');
        $this->assertCount(1, $activity->getTag());
        $this->assertTrue($activity->getTag()->contains($newTags[0]));
    }

    public function testSubmittingAMixOfAnExistingTagAndANewTagNameKeepsBoth(): void
    {
        $existingTag = $this->persistTag('existing-tag');
        $activity = $this->createTransientActivity();
        $form = $this->createActivityForm($activity);

        $form->submit([
            'tag' => [(string) $existingTag->getId(), 'another-new-tag'],
        ], false);

        $this->assertCount(2, $activity->getTag());
        $this->assertTrue($activity->getTag()->contains($existingTag));
    }

    public function testSwitchingFromOneExistingTagToAnotherReplacesIt(): void
    {
        $oldTag = $this->persistTag('old-tag');
        $newTag = $this->persistTag('new-tag');
        $activity = $this->createTransientActivity();
        $activity->addTag($oldTag);

        $form = $this->createActivityForm($activity);
        $form->submit([
            'tag' => [(string) $newTag->getId()],
        ], false);

        $this->assertCount(1, $activity->getTag());
        $this->assertTrue($activity->getTag()->contains($newTag));
        $this->assertFalse($activity->getTag()->contains($oldTag));
    }

    #[DataProvider('startPoints')]
    public function testStartCoordinatesRequireAValidStartPoint(string $startPoint, string $expectedPattern): void
    {
        $route = new Route()
            ->setGeohashes(['u0v90mey4wr9', 'u0v90rp9092c'])
            ->setStartpoint($startPoint);
        $activity = $this->createTransientActivity()
            ->setRoute($route);

        $this->assertMatchesRegularExpression($expectedPattern, $this->createActivityForm($activity)->get('start-coordinates')->getData());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function startPoints(): iterable
    {
        yield 'valid' => ['u0v90mey4w', '/^4\d\.\d+,\d+\.\d+$/'];
        yield 'empty' => ['', '/^$/'];
        yield 'invalid' => ['!', '/^$/'];
    }
}
