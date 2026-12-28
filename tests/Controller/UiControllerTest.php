<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\UiController;
use App\Tests\DataFixtures\AbstractFixturesAwareWebTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Routing\Loader\AttributeRouteControllerLoader;

#[Group('requiresKernel')]
#[Group('requiresClient')]
final class UiControllerTest extends AbstractFixturesAwareWebTestCase
{
    public function testTheSamplePageDoesNotExistInProduction(): void
    {
        $this->assertCount(0, new AttributeRouteControllerLoader('prod')->load(UiController::class));
        $this->assertCount(1, new AttributeRouteControllerLoader('dev')->load(UiController::class));
    }

    #[TestWith(['/_ui', 'runalyze'])]
    #[TestWith(['/_ui?theme=dark', 'runalyze-dark'])]
    public function testTheAddressSelectsTheTheme(string $address, string $theme): void
    {
        $page = $this->Client->request('GET', $address);

        $this->assertStatusCode(200, $this->Client);
        $this->assertSame($theme, $page->filter('html')->attr('data-theme'));
    }

    public function testErrorAndHelpBelongToTheirField(): void
    {
        $this->Client->request('GET', '/_ui');
        $page = $this->Client->submitForm('Save');

        $this->assertStatusCode(422, $this->Client);
        $title = $page->filter('#form_title');
        $this->assertSame('true', $title->attr('aria-invalid'));
        $this->assertSame('form_title_help form_title_error1', $title->attr('aria-describedby'));
        $this->assertSame('This value should not be blank.', $page->filter('#form_title_error1')->text());
        $this->assertSame('Shown in the calendar.', $page->filter('#form_title_help')->text());
    }

    public function testTheUnitIsPartOfTheFieldLabel(): void
    {
        $page = $this->Client->request('GET', '/_ui');

        $this->assertSame('kcal', $page->filter('label:has(> #form_energy)')->text());
    }

    public function testRadioButtonsAreGrouped(): void
    {
        $page = $this->Client->request('GET', '/_ui');

        $this->assertSame('Surface', $page->filter('fieldset:has(#form_surface) > legend')->text());
        $this->assertCount(3, $page->filter('fieldset input[type="radio"]'));
    }
}
