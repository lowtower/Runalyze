<?php

namespace App\Controller\Settings;

use App\Entity\Account;
use App\Form\Settings\PrivacyData;
use App\Form\Settings\PrivacyType;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class PrivacyController extends AbstractController
{
    public function __construct(
        private readonly ConfigurationUpdater $configurationUpdater,
        private readonly TranslatorInterface $translator,
        private readonly ConfigurationManager $configurationManager
    ) {}

    #[Route(path: '/settings/privacy', name: 'settings-privacy', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function settingsAccountAction(Request $request, #[CurrentUser] Account $account): Response
    {
        $privacyConfig = $this->configurationManager
            ->getList()
            ->getPrivacy();

        $privacy = new PrivacyData();
        $privacy->setDataFrom($privacyConfig);

        $form = $this->createForm(PrivacyType::class, $privacy, [
            'action' => $this->generateUrl('settings-privacy'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->configurationUpdater->updatePrivacyDetails($account, $privacy->getDataForConfiguration());

            $this->addFlash('success', $this->translator->trans('Your changes have been saved!'));
        }

        return $this->render('settings/privacy.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
