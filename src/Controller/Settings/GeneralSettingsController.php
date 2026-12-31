<?php

declare(strict_types=1);

namespace App\Controller\Settings;

use App\Component\Configuration\GeneralSettingsForm;
use App\Component\Search\SearchFormOptions;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\GeneralSettingsRenderer;
use App\Services\Configuration\SettingsSubmissionValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

#[IsGranted('ROLE_USER')]
final class GeneralSettingsController extends AbstractController
{
    /**
     * @throws Throwable if the settings cannot be updated or rendered
     */
    #[Route(path: '/settings/general', name: 'settings-general', methods: ['GET', 'POST'])]
    public function generalAction(
        Request $request,
        SearchFormOptions $formOptions,
        GeneralSettingsRenderer $generalSettingsRenderer,
        ConfigurationManager $configurationManager,
        SettingsSubmissionValidator $settingsSubmissionValidator,
        CsrfTokenManagerInterface $csrfTokenManager,
        #[CurrentUser]
        Account $account
    ): Response {
        $tab = GeneralSettingsForm::fromConfiguration(
            $configurationManager->getList($account),
            $formOptions->sportsForAccount($account->requireId())
        );
        $submitted = $request->isMethod('POST');
        $settings = $submitted ? $settingsSubmissionValidator->parseGeneralSettingsSubmission($request->request->all(), $tab) : [];

        return new Response($generalSettingsRenderer->render($account, $tab, $submitted, $settings, $csrfTokenManager->getToken('general_settings')->getValue()));
    }
}
