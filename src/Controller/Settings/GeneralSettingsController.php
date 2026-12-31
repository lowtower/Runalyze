<?php

declare(strict_types=1);

namespace App\Controller\Settings;

use App\Component\Configuration\GeneralSettingsForm;
use App\Component\Search\SearchFormOptions;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\GeneralSettingsUpdater;
use App\Services\Configuration\SettingsSubmissionValidator;
use App\Services\ReloadCommand;
use App\Services\ReloadFlag;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

#[IsGranted('ROLE_USER')]
final class GeneralSettingsController extends AbstractController
{
    private const string RESULT_FLASH = 'general_settings_result';

    /**
     * @throws Throwable if the settings cannot be updated or rendered
     */
    #[Route(path: '/settings/general', name: 'settings-general', methods: ['GET', 'POST'])]
    public function generalAction(
        Request $request,
        SearchFormOptions $formOptions,
        GeneralSettingsUpdater $settingsUpdater,
        ConfigurationManager $configurationManager,
        SettingsSubmissionValidator $settingsSubmissionValidator,
        #[CurrentUser]
        Account $account
    ): Response {
        $tab = GeneralSettingsForm::fromConfiguration(
            $configurationManager->getList($account),
            $formOptions->sportsForAccount($account->requireId())
        );
        $isFragment = $request->isXmlHttpRequest();
        $result = null;

        if ($request->isMethod('POST')) {
            $settings = $settingsSubmissionValidator->parseGeneralSettingsSubmission($request->request->all(), $tab);
            $result = $settingsUpdater->apply($account, $tab, $settings);

            if (! $isFragment) {
                $this->addFlash(self::RESULT_FLASH, $result['messages']);

                return $this->redirectToRoute('settings-general', status: Response::HTTP_SEE_OTHER);
            }
        }

        $session = $request->getSession();
        assert($session instanceof FlashBagAwareSessionInterface);
        $savedMessages = $isFragment ? [] : $session->getFlashBag()->get(self::RESULT_FLASH);

        return $this->render('settings/general/tab.html.twig', [
            'submitted' => $result !== null || $savedMessages !== [],
            'calendar_range' => $result['calendar_range'] ?? null,
            'messages' => $result['messages'] ?? array_merge(...$savedMessages),
            'reload_command' => ReloadCommand::render($result['reload_flag'] ?? ReloadFlag::NONE),
            'fieldsets' => $tab->fieldsets,
        ]);
    }
}
